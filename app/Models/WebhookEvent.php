<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** A Pixelforge webhook event we accepted, kept so a redelivery of the same event id is recognised and ignored. */
#[Guarded(['id'])]
class WebhookEvent extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
