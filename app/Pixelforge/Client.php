<?php

namespace App\Pixelforge;

use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The Pixelforge API. Every method returns the decoded body or throws PixelforgeException. */
class Client
{
    public function createGeneration(Generation $generation): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => $generation->uuid]) // a retry of the same generation can never create a second one
            ->post('generations', array_filter([
                'prompt' => $generation->prompt,
                'size' => $generation->size,
                'quality' => $generation->quality,
                'reference_images' => $generation->reference_images ?: null,
                'metadata' => ['generation_id' => $generation->uuid, 'user_id' => (string) $generation->user_id],
            ], fn ($v) => $v !== null)));
    }

    public function generation(string $pixelforgeId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('generations/'.rawurlencode($pixelforgeId)));
    }

    /** What Pixelforge billed this API key per UTC day: the source of truth for our provider costs. */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('usage', ['start_date' => $startDate, 'end_date' => $endDate]));
    }

    /** Current rates and token rules (no auth needed). Cached briefly: rates can change, so they're never hard-coded. */
    public function pricing(): array
    {
        return Cache::remember('pixelforge.pricing', now()->addMinutes(5), fn () => $this->send(fn (PendingRequest $http) => $http->get('pricing')));
    }

    private function send(callable $request): array
    {
        $http = Http::baseUrl(rtrim((string) config('services.pixelforge.base_url'), '/').'/')
            ->withToken((string) config('services.pixelforge.key'))
            ->acceptJson()->asJson()->connectTimeout(5)->timeout(20);

        try {
            $response = $request($http);
        } catch (ConnectionException $e) {
            throw new PixelforgeException(0, 'connection_failed', 'Could not reach Pixelforge: '.$e->getMessage());
        }

        return $response->successful() ? (array) $response->json() : throw $this->error($response);
    }

    private function error(Response $response): PixelforgeException
    {
        $error = (array) $response->json('error', []);
        $retryAfter = $response->header('Retry-After');

        return new PixelforgeException(
            $response->status(),
            (string) ($error['code'] ?? ($response->serverError() ? 'server_error' : 'http_'.$response->status())),
            (string) ($error['message'] ?? 'Pixelforge returned HTTP '.$response->status()),
            is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }
}
