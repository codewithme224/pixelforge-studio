<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One image generation. Ours from the moment the user submits ("pending"), Pixelforge's once it accepts it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property string $status
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimate_nano
 * @property int $estimate_max_nano
 * @property array<string, string>|null $rates
 * @property array<string, int>|null $usage
 * @property int|null $provider_cost_nano
 * @property int|null $charge_nano
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property int $submit_attempts
 * @property Carbon|null $submitted_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Guarded(['id'])]
class Generation extends Model
{
    public const PENDING = 'pending';

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    /** How far along each status is. A generation only ever moves forward, so late or repeated events can't undo it. */
    public const RANK = [self::PENDING => 0, self::QUEUED => 1, self::PROCESSING => 2, self::SUCCEEDED => 3, self::FAILED => 3];

    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array', 'rates' => 'array', 'usage' => 'array',
            'estimate_nano' => 'integer', 'estimate_max_nano' => 'integer', 'provider_cost_nano' => 'integer', 'charge_nano' => 'integer',
            'image_url_expires_at' => 'datetime', 'submitted_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinal(): bool
    {
        return $this->status === self::SUCCEEDED || $this->status === self::FAILED;
    }
}
