<?php

namespace App\Console\Commands;

use App\Generations\Sync;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\Client;
use App\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The safety net for webhooks. Delivery isn't guaranteed, so generations that have been running for a while without
 * an update are fetched from Pixelforge and brought up to date the same way a webhook would. Runs every minute.
 */
#[Signature('generations:sync')]
#[Description('Poll Pixelforge for generations whose webhooks are overdue')]
class SyncGenerations extends Command
{
    public function handle(Client $pixelforge, Sync $sync): int
    {
        // queued/processing for over 2 minutes without news ([slow] ones take up to 90 s): ask Pixelforge directly.
        // At most 20 per run, well inside the 60 requests a minute shared with new submissions.
        $stale = Generation::whereIn('status', [Generation::QUEUED, Generation::PROCESSING])->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', now()->subMinutes(2))->orderBy('updated_at')->limit(20)->get();
        foreach ($stale as $generation) {
            try {
                $sync->apply($pixelforge->generation($generation->pixelforge_id));
                $generation->touch(); // so a generation that's genuinely still running isn't asked about every minute
            } catch (PixelforgeException $e) {
                $this->warn("{$generation->pixelforge_id}: {$e->errorCode}");
            }
        }

        // still ours after 25 minutes means its submit job was lost (a worker died): send it again. The same
        // Idempotency-Key means that if Pixelforge did create it, we get that generation back, not a new one.
        Generation::where('status', Generation::PENDING)->where('updated_at', '<', now()->subMinutes(25))->limit(20)->get()
            ->each(function (Generation $g) {
                $g->touch();
                SubmitGeneration::dispatch($g->id);
            });

        return self::SUCCESS;
    }
}
