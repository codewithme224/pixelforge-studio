<?php

namespace App\Jobs;

use App\Generations\Sync;
use App\Models\Generation;
use App\Pixelforge\Client;
use App\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a generation to Pixelforge. Rate limits, the concurrency limit and overloads are retried after Retry-After
 * (backing off further each time); every attempt carries the same Idempotency-Key, so a retry after a timeout can
 * never create a second generation. Anything Pixelforge refuses outright fails the generation at no cost.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Retries for rate limits, overloads and network errors before giving up. */
    public const MAX_ATTEMPTS = 6;

    public int $tries = 200; // bounded in practice by MAX_ATTEMPTS and retryUntil

    public function __construct(public int $generationId) {}

    /** Waiting for a free slot under the 3-at-once concurrency limit is normal; waiting longer than this isn't. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(20);
    }

    public function handle(Client $client, Sync $sync): void
    {
        $generation = Generation::find($this->generationId);
        if (! $generation || $generation->status !== Generation::PENDING) {
            return; // already accepted (perhaps a webhook arrived first) or already failed
        }

        try {
            $sync->apply($client->createGeneration($generation));
        } catch (PixelforgeException $e) {
            if ($e->errorCode === 'concurrency_limit_exceeded') {
                $this->release($e->retryAfter ?? 5); // ours is waiting for one of the 3 slots: not a failure

                return;
            }
            $generation->increment('submit_attempts');
            if ($e->retryable() && $generation->submit_attempts < self::MAX_ATTEMPTS) {
                $this->release(max($e->retryAfter ?? 0, min(60, 2 ** $generation->submit_attempts)));

                return;
            }
            $sync->failBeforeAccepted($generation, $e->errorCode, self::message($e));
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($generation = Generation::find($this->generationId)) {
            app(Sync::class)->failBeforeAccepted($generation, 'submit_timeout', 'Pixelforge stayed busy for too long, so this was cancelled. You were not charged.');
        }
    }

    /** What the user sees when it never got started. They were never charged, so every message says so. */
    public static function message(PixelforgeException $e): string
    {
        return match ($e->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy. You were not charged.',
            'daily_limit_exceeded' => 'The daily generation limit is used up. It resets at midnight UTC. You were not charged.',
            'overloaded', 'server_error' => 'Pixelforge was overloaded and kept refusing new work, so we stopped retrying. You were not charged.',
            'rate_limit_exceeded' => 'Too many requests to Pixelforge right now, so we stopped retrying. You were not charged.',
            'connection_failed' => 'We could not reach Pixelforge. You were not charged.',
            default => "Pixelforge refused this request ({$e->getMessage()}). You were not charged.",
        };
    }
}
