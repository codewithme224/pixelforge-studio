<?php

namespace App\Http\Controllers;

use App\Generations\Sync;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Pixelforge's webhooks. Each request is checked against the signing secret (HMAC-SHA256 of "<timestamp>.<raw body>",
 * timestamps older than 5 minutes refused). Recording the event id and applying the event happen in one transaction:
 * a redelivered event finds its id already there and changes nothing, and if applying fails nothing is recorded, we
 * answer 500, and Pixelforge's retry gets a clean second chance.
 */
class PixelforgeWebhookController extends Controller
{
    public const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request, Sync $sync): Response
    {
        $payload = $request->getContent();
        if (! self::validSignature($payload, (string) $request->header('Pixelforge-Signature'), (string) config('services.pixelforge.webhook_secret'))) {
            return response('Invalid signature.', 400);
        }
        $event = json_decode($payload, true);
        if (! is_array($event) || empty($event['id']) || empty($event['type'])) {
            return response('Not a Pixelforge event.', 400);
        }

        $fresh = DB::transaction(function () use ($event, $request, $sync) {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'], 'type' => $event['type'], 'pixelforge_id' => $event['data']['object']['id'] ?? null,
                'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt', 1),
                'payload' => json_encode($event), 'created_at' => now(),
            ]);
            if ($inserted && str_starts_with($event['type'], 'generation.') && is_array($event['data']['object'] ?? null)) {
                $sync->apply($event['data']['object']);
            }

            return $inserted > 0;
        });

        return response($fresh ? '' : 'Duplicate event, already handled.', $fresh ? 204 : 200);
    }

    public static function validSignature(string $payload, string $header, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }
        $timestamp = (int) ($parts['t'] ?? 0);
        if ($secret === '' || $timestamp === 0 || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', "{$timestamp}.{$payload}", $secret), $parts['v1'] ?? '');
    }
}
