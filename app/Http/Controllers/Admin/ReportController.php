<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Client;
use App\Pixelforge\PixelforgeException;
use App\Support\Nano;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The operators' report: what users were charged, what Pixelforge charged us, and the profit, per UTC day and per user.
 * Days are the UTC day a generation COMPLETED, because that's the day Pixelforge bills it on, so our provider cost per
 * day can be checked line by line against GET /v1/usage for this environment's API key.
 */
class ReportController extends Controller
{
    public function __invoke(Request $request, Client $pixelforge): Response
    {
        $data = $request->validate(['start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d']]);
        $end = Carbon::parse($data['end'] ?? now('UTC')->toDateString(), 'UTC');
        $start = Carbon::parse($data['start'] ?? $end->copy()->subDays(13)->toDateString(), 'UTC');
        if ($start->gt($end) || $start->diffInDays($end) > 91) {
            $start = $end->copy()->subDays(13);
        }

        $rows = Generation::query()->where('status', Generation::SUCCEEDED)
            ->whereBetween('completed_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->groupBy(DB::raw('DATE(completed_at)'), 'user_id')
            ->get([DB::raw('DATE(completed_at) as day'), 'user_id', DB::raw('COUNT(*) as generations'),
                DB::raw('SUM(charge_nano) as charged'), DB::raw('SUM(provider_cost_nano) as provider')])
            ->map(fn ($r) => ['day' => (string) $r->day, 'user_id' => $r->user_id, 'generations' => (int) $r->generations, 'charged' => (int) $r->charged, 'provider' => (int) $r->provider]);
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get(['id', 'name', 'email'])->keyBy('id');

        [$reported, $usageError] = $this->usage($pixelforge, $start, $end);
        $days = [];
        for ($d = $end->copy(); $d->gte($start); $d->subDay()) {
            $day = $d->toDateString();
            $ofDay = $rows->where('day', $day);
            $provider = $ofDay->sum('provider');
            $days[] = [
                'day' => $day, 'generations' => $ofDay->sum('generations'), 'charged' => $ofDay->sum('charged'), 'provider' => $provider,
                'profit' => $ofDay->sum('charged') - $provider,
                'pixelforge' => $reported[$day] ?? null, // what Pixelforge says it billed; should equal provider exactly
                'users' => $ofDay->map(fn ($r) => [...$r, 'name' => $users[$r['user_id']]->name ?? '?', 'profit' => $r['charged'] - $r['provider']])->values(),
            ];
        }
        $byUser = $rows->groupBy('user_id')->map(fn ($rs, $id) => [
            'user_id' => $id, 'name' => $users[$id]->name ?? '?', 'email' => $users[$id]->email ?? '',
            'generations' => $rs->sum('generations'), 'charged' => $rs->sum('charged'), 'provider' => $rs->sum('provider'),
            'profit' => $rs->sum('charged') - $rs->sum('provider'),
        ])->sortByDesc('charged')->values();

        return Inertia::render('admin/Report', [
            'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'days' => $days, 'users' => $byUser, 'usageError' => $usageError,
            'totals' => ['generations' => $rows->sum('generations'), 'charged' => $rows->sum('charged'), 'provider' => $rows->sum('provider'),
                'profit' => $rows->sum('charged') - $rows->sum('provider'), 'pixelforge' => $reported ? array_sum($reported) : null],
        ]);
    }

    /** @return array{0: array<string, int>, 1: ?string} Pixelforge's billed cost per day, in nanodollars */
    private function usage(Client $pixelforge, Carbon $start, Carbon $end): array
    {
        try {
            $usage = $pixelforge->usage($start->toDateString(), $end->toDateString());

            return [collect($usage['data'] ?? [])->mapWithKeys(fn ($d) => [$d['date'] => Nano::fromDecimal($d['cost_usd'])])->all(), null];
        } catch (PixelforgeException $e) {
            return [[], 'Could not load Pixelforge usage: '.$e->getMessage()];
        }
    }
}
