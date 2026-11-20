<?php

use App\Billing\Cost;
use App\Generations\Sync;
use App\Jobs\SubmitGeneration;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Client;
use App\Support\Nano;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.pixelforge.key' => 'pf_test', 'services.pixelforge.webhook_secret' => 'whsec_test', 'services.pixelforge.base_url' => 'https://pf.test/v1']);
    Http::preventStrayRequests();
    Http::fake(['pf.test/v1/pricing' => Http::response(['object' => 'pricing', ...pricing()])]);
    $this->user = User::factory()->create(['balance_nano' => Nano::dollars(2)]);
});

function pfObject(Generation $g, string $status, array $extra = []): array
{
    return [
        'id' => $g->pixelforge_id ?? 'gen_'.$g->id, 'object' => 'generation', 'status' => $status, 'prompt' => $g->prompt,
        'size' => $g->size, 'quality' => $g->quality, 'reference_images' => $g->reference_images,
        'metadata' => ['generation_id' => $g->uuid], 'rates' => pricing()['rates'], 'usage' => null, 'error' => null,
        'image_url' => null, 'image_url_expires_at' => null, 'created_at' => '2026-11-20T10:00:00Z', 'started_at' => null, 'completed_at' => null, ...$extra,
    ];
}

function succeeded(Generation $g, int $reasoning = 3000): array
{
    return pfObject($g, 'succeeded', [
        'usage' => ['input_text_tokens' => 9, 'input_image_tokens' => 0, 'output_tokens' => 1100, 'reasoning_tokens' => $reasoning, 'total_tokens' => 1109 + $reasoning],
        'image_url' => 'https://pf.test/images/x.png', 'image_url_expires_at' => '2026-11-21T10:00:20Z',
        'started_at' => '2026-11-20T10:00:02Z', 'completed_at' => '2026-11-20T10:00:20Z',
    ]);
}

function webhook(array $object, string $type, ?string $eventId = null, ?int $at = null)
{
    $body = json_encode(['id' => $eventId ?? 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'created_at' => '2026-11-20T10:00:20Z', 'data' => ['object' => $object]]);
    $t = $at ?? time();
    $sig = hash_hmac('sha256', "{$t}.{$body}", 'whsec_test');

    return test()->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => "t={$t},v1={$sig}"], $body);
}

function submitted(): Generation
{
    Queue::fake();
    test()->actingAs(test()->user)->post('/generations', ['prompt' => 'A lighthouse at dawn', 'size' => '1024x1024', 'quality' => 'medium'])->assertSessionHasNoErrors();

    return Generation::latest('id')->first();
}

test('submitting holds the maximum price and queues the request', function () {
    $g = submitted();
    expect($g->status)->toBe('pending')->and($g->estimate_max_nano)->toBeGreaterThan($g->estimate_nano)
        ->and($this->user->fresh()->balance_nano)->toBe(Nano::dollars(2) - $g->estimate_max_nano);
    Queue::assertPushed(SubmitGeneration::class);
});

test('a user who cannot afford the maximum is blocked before anything is sent', function () {
    $this->user->forceFill(['balance_nano' => 1000])->save();
    Queue::fake();
    $this->actingAs($this->user)->post('/generations', ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'high'])->assertSessionHasErrors('balance');
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the submit job sends our uuid as the Idempotency-Key and metadata, and records the acceptance', function () {
    $g = submitted();
    Http::fake(['pf.test/v1/generations' => fn ($r) => Http::response(pfObject($g, 'queued', ['id' => 'gen_abc']), 202)]);
    (new SubmitGeneration($g->id))->handle(app(Client::class), app(Sync::class));

    Http::assertSent(fn ($r) => $r->hasHeader('Idempotency-Key', $g->uuid) && $r['metadata']['generation_id'] === $g->uuid && ! isset($r['reference_images']));
    expect($g->fresh())->status->toBe('queued')->pixelforge_id->toBe('gen_abc');
});

test('a webhook can arrive before our create request returns, and the late response does not move it back', function () {
    $g = submitted();
    webhook(pfObject($g, 'processing', ['id' => 'gen_abc']), 'generation.processing')->assertNoContent();
    expect($g->fresh()->status)->toBe('processing');
    Http::fake(['pf.test/v1/generations' => Http::response(pfObject($g, 'queued', ['id' => 'gen_abc']), 202)]);
    (new SubmitGeneration($g->id))->handle(app(Client::class), app(Sync::class)); // returns early: no longer pending
    expect($g->fresh()->status)->toBe('processing');
});

test('success records the exact cost once, even when the event is delivered twice', function () {
    $g = submitted();
    $before = $this->user->fresh()->balance_nano + $g->estimate_max_nano;
    $object = succeeded($g);
    webhook($object, 'generation.succeeded', 'evt_1')->assertNoContent();
    webhook($object, 'generation.succeeded', 'evt_1')->assertOk(); // same event again

    $cost = Cost::provider($object['usage'], pricing()['rates']); // 9×5 + 1100×40 + 3000×12.5 = 81,545 µ$ → $0.081545
    $g->refresh();
    expect($cost)->toBe(81_545_000)
        ->and($g->status)->toBe('succeeded')->and($g->provider_cost_nano)->toBe($cost)->and($g->charge_nano)->toBe(Cost::charge($cost))
        ->and($this->user->fresh()->balance_nano)->toBe($before - Cost::charge($cost))
        ->and(CreditEntry::where('generation_id', $g->id)->where('kind', 'charge')->count())->toBe(1);
});

test('the same outcome under a different event id is still only charged once', function () {
    $g = submitted();
    webhook(succeeded($g), 'generation.succeeded', 'evt_a');
    webhook(succeeded($g), 'generation.succeeded', 'evt_b')->assertNoContent();
    expect(CreditEntry::where('generation_id', $g->id)->where('kind', 'charge')->count())->toBe(1);
});

test('events out of order never move a finished generation back', function () {
    $g = submitted();
    webhook(succeeded($g), 'generation.succeeded');
    webhook(pfObject($g, 'processing'), 'generation.processing'); // a retried earlier event, arriving late
    webhook(pfObject($g, 'queued'), 'generation.processing');
    expect($g->fresh()->status)->toBe('succeeded');
});

test('a failed generation is free and its hold comes back', function () {
    $g = submitted();
    webhook(pfObject($g, 'failed', ['error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'], 'completed_at' => '2026-11-20T10:00:09Z']), 'generation.failed');
    $g->refresh();
    expect($g->status)->toBe('failed')->and($g->charge_nano)->toBe(0)->and($g->error_message)->toContain('could not produce')
        ->and($this->user->fresh()->balance_nano)->toBe(Nano::dollars(2));
    webhook(succeeded($g), 'generation.succeeded'); // nonsense after a final failure: ignored
    expect($g->fresh()->status)->toBe('failed')->and($this->user->fresh()->balance_nano)->toBe(Nano::dollars(2));
});

test('bad, missing and stale signatures are refused', function () {
    $g = submitted();
    $body = json_encode(['id' => 'evt_x', 'type' => 'generation.succeeded', 'data' => ['object' => succeeded($g)]]);
    $t = time();
    $this->call('POST', '/webhooks/pixelforge', [], [], [], ['HTTP_PIXELFORGE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", 'wrong')], $body)->assertStatus(400);
    $this->call('POST', '/webhooks/pixelforge', [], [], [], [], $body)->assertStatus(400);
    webhook(succeeded($g), 'generation.succeeded', null, time() - 600)->assertStatus(400); // replayed 10 minutes later
    expect($g->fresh()->status)->toBe('pending');
});

test('ping events and other environments\' generations are accepted and ignored', function () {
    webhook(['id' => 'gen_elsewhere', 'status' => 'succeeded', 'metadata' => ['generation_id' => 'not-a-uuid']], 'generation.succeeded')->assertNoContent();
    $this->call('POST', '/webhooks/pixelforge', [], [], [], ['HTTP_PIXELFORGE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.{"id":"evt_p","type":"ping"}', 'whsec_test')], '{"id":"evt_p","type":"ping"}')->assertNoContent();
});

test('the concurrency limit waits for a slot without counting as a failure', function () {
    $g = submitted();
    Http::fake(['pf.test/v1/generations' => Http::response(['error' => ['code' => 'concurrency_limit_exceeded', 'message' => 'Too many']], 429, ['Retry-After' => '5'])]);
    $job = (new SubmitGeneration($g->id))->withFakeQueueInteractions();
    $job->handle(app(Client::class), app(Sync::class));
    $job->assertReleased(5);
    expect($g->fresh())->status->toBe('pending')->submit_attempts->toBe(0);
});

test('overloads are retried with backoff, then given up on at no cost', function () {
    $g = submitted();
    Http::fake(['pf.test/v1/generations' => Http::response(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503, ['Retry-After' => '2'])]);
    $job = (new SubmitGeneration($g->id))->withFakeQueueInteractions();
    $job->handle(app(Client::class), app(Sync::class));
    $job->assertReleased(2); // max(Retry-After 2, 2^1)
    $g->update(['submit_attempts' => SubmitGeneration::MAX_ATTEMPTS - 1]);
    (new SubmitGeneration($g->id))->withFakeQueueInteractions()->handle(app(Client::class), app(Sync::class));
    expect($g->fresh())->status->toBe('failed')->error_code->toBe('overloaded')->charge_nano->toBe(0)
        ->and($this->user->fresh()->balance_nano)->toBe(Nano::dollars(2));
});

test('a rejected prompt fails straight away, free', function () {
    $g = submitted();
    Http::fake(['pf.test/v1/generations' => Http::response(['error' => ['code' => 'content_policy_violation', 'message' => 'No']], 400)]);
    (new SubmitGeneration($g->id))->withFakeQueueInteractions()->handle(app(Client::class), app(Sync::class));
    expect($g->fresh())->status->toBe('failed')->error_message->toContain('content policy')
        ->and($this->user->fresh()->balance_nano)->toBe(Nano::dollars(2));
});

test('polling brings a generation up to date when its webhook never arrives', function () {
    $g = submitted();
    $g->forceFill(['status' => 'processing', 'pixelforge_id' => 'gen_abc', 'updated_at' => now()->subMinutes(5)])->saveQuietly();
    Http::fake(['pf.test/v1/generations/gen_abc' => Http::response(succeeded($g->fresh()))]);
    $this->artisan('generations:sync')->assertSuccessful();
    expect($g->fresh()->status)->toBe('succeeded')->and($g->fresh()->charge_nano)->toBeGreaterThan(0);
});

test('the studio shows generations with live status, and buying credits adds to the balance', function () {
    submitted();
    $this->actingAs($this->user)->get('/studio')->assertInertia(fn ($p) => $p->component('Studio')->has('generations.data', 1)->where('generations.data.0.status', 'pending'));
    $before = $this->user->fresh()->balance_nano;
    $this->actingAs($this->user)->post('/credits', ['dollars' => 10]);
    $this->actingAs($this->user)->post('/credits', ['dollars' => 1000])->assertSessionHasErrors('dollars');
    expect($this->user->fresh()->balance_nano)->toBe($before + Nano::dollars(10));
});

test('the admin report matches Pixelforge usage per completed UTC day, and only admins can see it', function () {
    $g = submitted();
    webhook(succeeded($g), 'generation.succeeded');
    $cost = $g->fresh()->provider_cost_nano;
    Http::fake(['pf.test/v1/usage*' => Http::response(['data' => [['date' => '2026-11-20', 'generations' => 1, 'cost_usd' => Nano::toDecimal($cost)]]])]);

    $this->actingAs($this->user)->get('/admin/report')->assertForbidden();
    $this->user->forceFill(['is_admin' => true])->save();
    $this->actingAs($this->user)->get('/admin/report?start=2026-11-19&end=2026-11-20')->assertInertia(fn ($p) => $p
        ->component('admin/Report')
        ->where('days.0.day', '2026-11-20')->where('days.0.provider', $cost)->where('days.0.pixelforge', $cost)
        ->where('days.0.charged', Cost::charge($cost))->where('days.0.profit', Cost::charge($cost) - $cost)
        ->where('users.0.generations', 1));
});
