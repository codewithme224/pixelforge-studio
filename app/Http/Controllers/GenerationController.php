<?php

namespace App\Http\Controllers;

use App\Billing\Estimator;
use App\Billing\Ledger;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Client;
use App\Pixelforge\PixelforgeException;
use App\Support\Nano;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    /** The studio: the prompt form with its live price, and the user's generations with live status. */
    public function index(Request $request, Client $pixelforge): Response
    {
        $generations = $request->user()->generations()->latest('id')->paginate(18);

        return Inertia::render('Studio', [
            'pricing' => fn () => $this->pricing($pixelforge),
            'generations' => $generations->through(fn (Generation $g) => self::present($g)),
            'balance' => $request->user()->balance_nano,
            'stats' => fn () => $this->stats($request->user()),
            'sizes' => Generation::SIZES,
            'qualities' => Generation::QUALITIES,
        ]);
    }

    public function store(Request $request, Client $pixelforge, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::in(Generation::SIZES)],
            'quality' => ['required', Rule::in(Generation::QUALITIES)],
            'reference_images' => ['array', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https', 'max:2048'],
        ]);
        $data['reference_images'] = array_values($data['reference_images'] ?? []);
        $pricing = $this->pricing($pixelforge) ?? throw ValidationException::withMessages(['prompt' => 'Pixelforge pricing is unavailable right now, so we can\'t price this. Try again in a moment.']);
        $estimate = Estimator::estimate($pricing, $data['prompt'], $data['size'], $data['quality'], count($data['reference_images']));

        $generation = DB::transaction(function () use ($request, $data, $estimate, $ledger) {
            // lock the user so two quick submits can't both spend the same credit
            $user = User::whereKey($request->user()->id)->lockForUpdate()->first();
            if ($user->balance_nano < $estimate['max']) {
                throw ValidationException::withMessages(['balance' => 'Not enough credit: this can cost up to $'.Nano::toDecimal($estimate['max']).' and you have $'.Nano::toDecimal(max(0, $user->balance_nano)).'. Buy credits to continue.']);
            }
            $generation = $user->generations()->create([...$data, 'uuid' => (string) Str::uuid(), 'status' => Generation::PENDING,
                'estimate_nano' => $estimate['likely'], 'estimate_max_nano' => $estimate['max']]);
            $ledger->hold($generation);

            return $generation;
        });
        SubmitGeneration::dispatch($generation->id)->afterCommit();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Submitted. Most images take 10–40 seconds.']);

        return back();
    }

    /** @return array<string, mixed> */
    public static function present(Generation $g): array
    {
        return [
            'id' => $g->id, 'status' => $g->status, 'prompt' => $g->prompt, 'size' => $g->size, 'quality' => $g->quality,
            'reference_images' => $g->reference_images, 'estimate' => $g->estimate_nano, 'estimate_max' => $g->estimate_max_nano,
            'charge' => $g->charge_nano, 'usage' => $g->usage, 'error' => $g->error_message,
            'image_url' => $g->image_url, 'image_expired' => $g->image_url_expires_at?->isPast() ?? false,
            'created_at' => $g->created_at->toIso8601String(), 'completed_at' => $g->completed_at?->toIso8601String(),
            'retrying' => $g->status === Generation::PENDING && $g->submit_attempts > 0,
        ];
    }

    /** @return array{images: int, spent: int, average: int, failed: int} */
    private function stats(User $user): array
    {
        $done = $user->generations()->where('status', Generation::SUCCEEDED);
        $images = (clone $done)->count();
        $spent = (int) (clone $done)->sum('charge_nano');

        return ['images' => $images, 'spent' => $spent, 'average' => $images ? intdiv($spent, $images) : 0,
            'failed' => $user->generations()->where('status', Generation::FAILED)->count()];
    }

    private function pricing(Client $pixelforge): ?array
    {
        try {
            return $pixelforge->pricing();
        } catch (PixelforgeException) {
            return null;
        }
    }
}
