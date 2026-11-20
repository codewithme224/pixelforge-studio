<?php

namespace App\Generations;

use App\Billing\Cost;
use App\Billing\Ledger;
use App\Models\Generation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brings our record of a generation up to date from a Pixelforge generation object, whichever way it arrived: the
 * create response, a webhook, or polling. It is safe to call with the same object any number of times, in any order:
 * the row is locked, a generation only moves forward (queued → processing → succeeded | failed), and money moves only
 * on the single transition into a final status.
 */
class Sync
{
    public function __construct(private Ledger $ledger) {}

    public function apply(array $object): ?Generation
    {
        return DB::transaction(function () use ($object) {
            $generation = $this->find($object);
            if (! $generation) {
                return null; // not ours (another environment's key, or a test event)
            }
            $generation->pixelforge_id ??= $object['id'];
            $generation->rates ??= $object['rates'] ?? null;
            $generation->submitted_at ??= $this->time($object['created_at'] ?? null);
            $to = (string) ($object['status'] ?? '');

            if (isset(Generation::RANK[$to]) && Generation::RANK[$to] > Generation::RANK[$generation->status]) {
                $generation->status = $to;
                $generation->started_at ??= $this->time($object['started_at'] ?? null);
                if ($to === Generation::SUCCEEDED) {
                    $generation->fill([
                        'usage' => $object['usage'],
                        'image_url' => $object['image_url'],
                        'image_url_expires_at' => $this->time($object['image_url_expires_at'] ?? null),
                        'completed_at' => $this->time($object['completed_at'] ?? null) ?? now(),
                        // billed at the rates fixed when Pixelforge created it, which it sends on every object
                        'provider_cost_nano' => $cost = Cost::provider($object['usage'], $object['rates']),
                        'charge_nano' => Cost::charge($cost),
                    ])->save();
                    $this->ledger->settle($generation);
                } elseif ($to === Generation::FAILED) {
                    $generation->fill([
                        'error_code' => $object['error']['code'] ?? 'generation_failed',
                        'error_message' => Str::limit((string) ($object['error']['message'] ?? 'The generation failed.'), 490),
                        'completed_at' => $this->time($object['completed_at'] ?? null) ?? now(),
                        'provider_cost_nano' => 0, 'charge_nano' => 0,
                    ])->save();
                    $this->ledger->release($generation);
                }
            }
            $generation->save();

            return $generation;
        });
    }

    /** Pixelforge refused it (or we gave up retrying) before it was ever created: nothing to pay, hold given back. */
    public function failBeforeAccepted(Generation $generation, string $code, string $message): void
    {
        DB::transaction(function () use ($generation, $code, $message) {
            $locked = Generation::whereKey($generation->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== Generation::PENDING) {
                return; // it was accepted after all (e.g. a webhook raced us)
            }
            $locked->fill(['status' => Generation::FAILED, 'error_code' => $code, 'error_message' => Str::limit($message, 490),
                'completed_at' => now(), 'provider_cost_nano' => 0, 'charge_nano' => 0])->save();
            $this->ledger->release($locked);
        });
    }

    /** By our uuid in metadata first (it can arrive before we know Pixelforge's id), else by Pixelforge's id. */
    private function find(array $object): ?Generation
    {
        $uuid = $object['metadata']['generation_id'] ?? null;
        if (is_string($uuid) && Str::isUuid($uuid) && ($found = Generation::where('uuid', $uuid)->lockForUpdate()->first())) {
            return $found;
        }

        return isset($object['id']) ? Generation::where('pixelforge_id', $object['id'])->lockForUpdate()->first() : null;
    }

    private function time(?string $iso): ?Carbon
    {
        return $iso ? Carbon::parse($iso)->utc() : null;
    }
}
