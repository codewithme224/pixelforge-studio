# Pixelforge Studio

Users write a prompt, see what it will cost, and generate an image through the Pixelforge API. They pay Pixelforge's cost plus 25%, worked out exactly from token usage. Failed generations are free.

Built with Laravel 13, Vue 3, Inertia, Tailwind and Postgres, on the Laravel Vue starter kit.

- **Studio** (`/studio`): the prompt form with a live price, and the user's generations with live status, estimated and actual cost, and the image.
- **Credits:** each user has a balance. "Buy credits" adds $5, $10 or $25 without taking a payment, and new accounts start with $2. Generating is blocked when the balance can't cover the most an image could cost.
- **Admin report** (`/admin/report`, admins only): what users were charged, what Pixelforge charged us, and the profit, per UTC day and per user. It also shows Pixelforge's own figure for each day from `GET /v1/usage`, so they can be compared.

## Money

**Every amount is a whole number of nanodollars** (1 USD = 1,000,000,000), stored in `bigint` columns. Pixelforge reports costs as exact decimals with nine places, so integers hold every amount exactly, and no float ever touches money. The helpers are in `App\Support\Nano`, and the only place usage becomes money is `App\Billing\Cost`.

- **Provider cost:** Σ tokens × rate, where rates are dollars per 1M tokens. A rate of $12.50 per 1M tokens is exactly 12,500 nanodollars per token, so with Pixelforge's rates the division is exact. If a rate ever had more than three decimal places, the result is rounded half up to the nanodollar, the precision Pixelforge reports in.
- **Rates:** each cost uses the rates on the generation object itself, which Pixelforge fixes when it creates the generation. They are never hard-coded.
- **User price:** provider cost × 1.25, **rounded up** to the nanodollar. A fraction of a nanodollar is never lost on our side. The most a user can lose to this rounding is $0.000000001 per image.
- **Displayed prices:** shown rounded (`$0.0815`), with the exact nine-decimal figure on hover. The admin report compares exact integers, never display strings.

## The price before generating

Some of the cost is exact: output tokens are fixed by size and quality, and each reference image is 765 tokens. Two parts are not known until the image finishes:

- **Text tokens** are within ±15% of `ceil(characters / 4)`.
- **Reasoning tokens** fall somewhere in a range set by the quality.

So the form shows three figures:

- **A likely price:** the estimated text tokens with mid-range reasoning.
- **A range:** the cheapest and the most it can cost.
- **The amount held:** the maximum. It's taken off the balance while the image runs, and swapped for the real charge when it finishes.

The variance is applied in basis points rather than floats. 20 tokens × 1.15 is 23 here; float maths gives 23.000000000000004, which rounds up to 24.

`resources/js/lib/estimate.ts` mirrors `App\Billing\Estimator` so the price updates as you type. The server works the estimate out again on submit, and its figure is the one that's held and stored.

## Never charged twice, failed means free

The balance and the ledger change together, in one transaction (`App\Billing\Ledger`):

| When | Ledger entries | Balance |
|---|---|---|
| Submit | `hold`: −maximum | Held amount taken off |
| Succeeds | `release`: +maximum, then `charge`: −actual | Ends up −actual |
| Fails | `release`: +maximum | Unchanged |

`credit_entries` has a unique index on `(generation_id, kind)`, so a second charge for one generation is impossible at the database level. Submitting locks the user's row, so two quick submits can't spend the same credit.

## Pixelforge's failures

Submitting runs in a queued job, `SubmitGeneration`:

- **One generation is never created twice.** Our generation's UUID is created before anything is sent. Every attempt uses it as the `Idempotency-Key` and as `metadata.generation_id`, so a retry after a timeout returns the same generation.
- **`concurrency_limit_exceeded`** (more than three running at once) is a normal wait for a slot, not a failure. The job waits for `Retry-After` and tries again, for up to 20 minutes.
- **`rate_limit_exceeded`, `overloaded`, 5xx responses and network errors** are retried after `max(Retry-After, 2^attempt)` seconds, capped at 60, up to 6 times. After that it fails, at no cost.
- **`content_policy_violation`, `daily_limit_exceeded` and validation errors** fail at once. The user sees a plain message, and is told they weren't charged.

## Webhooks: twice, out of order, early, or never

`PixelforgeWebhookController`:

1. **Checks the signature:** HMAC-SHA256 of `"{t}.{raw body}"` with the key's signing secret, compared in constant time. Timestamps more than 5 minutes old are refused, so a captured request can't be replayed. The route sits outside the web middleware, so it has no session and no CSRF check; the signature is the authentication.
2. **Records the event and applies it in one transaction.** `webhook_events.event_id` is unique. A redelivered event finds its id already there and changes nothing. If applying fails, the transaction rolls back, nothing is recorded, we answer 500, and Pixelforge's retry gets a clean second attempt.

`App\Generations\Sync::apply()` handles every Pixelforge generation object, whether it came from the create response, a webhook or polling:

- It locks the row first.
- A status only moves forward: `pending → queued → processing → succeeded | failed`. A late `generation.processing` can't undo a success, and money moves only on the one transition into a final status.
- It finds the generation by `metadata.generation_id` first, so a webhook that arrives before our create request returns still lands on the right row.
- It ignores events for generations that aren't ours, such as another environment's key or a test ping.

**Polling covers webhooks that never arrive.** `generations:sync` runs every minute. It fetches generations that have been queued or processing for over 2 minutes, at most 20 per run so it stays inside the 60 requests a minute shared with new submissions. It also re-sends generations whose submit job was lost, which is safe because of the idempotency key.

## Admin report

The report groups days by when each generation **completed** (UTC), because that's how Pixelforge bills. Each day shows our provider cost next to what `GET /v1/usage` reports for this environment's API key, with a tick when they're equal to the nanodollar. Click a day to see it split by user.

## Running it

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
# set DB_*, PIXELFORGE_API_KEY and PIXELFORGE_WEBHOOK_SECRET (one Pixelforge key per environment)
php artisan migrate
php artisan queue:work        # sends generations to Pixelforge
php artisan schedule:work     # generations:sync, every minute
php artisan app:admin you@example.com   # see the admin report
```

Point the key's webhook URL in the Pixelforge dashboard at `https://<your host>/webhooks/pixelforge`. For local development, use a tunnel such as `cloudflared tunnel --url http://localhost:8000`.

## Tests

```bash
php artisan test
```

They cover:

- Cost and estimate maths against the worked examples in the Pixelforge docs.
- Holds, settlement and refunds.
- Duplicate events, including the same outcome arriving under a different event id.
- Out-of-order events, and webhooks that arrive before the create request returns.
- Bad, missing and stale signatures.
- Concurrency waits, overload retries, rejected prompts, and the polling fallback.
- The admin report matching Pixelforge's usage.

To try failure handling against the real API, put `[fail]`, `[slow]`, `[duplicate]`, `[overloaded]` or `[blocked]` in a prompt.

## Decisions I'd raise in review

- **Rounding:** the markup rounds up to the nanodollar, and that's a business decision. The alternative is to round only the user's total and carry the remainder forward.
- **Webhooks are processed inline.** Applying one event is a few indexed writes, well inside Pixelforge's 10-second limit, and it makes exactly-once handling a single transaction. If processing ever got slow, the event row could be inserted and a job dispatched from the same transaction.
- **Images are not copied.** Pixelforge URLs expire after 24 hours, which the brief allows. With more time I'd copy each image to S3 when its success event arrives.
- **Holds use the maximum.** A user can't start an image they couldn't afford in the worst case. Holding the likely price instead would let them go slightly negative.
