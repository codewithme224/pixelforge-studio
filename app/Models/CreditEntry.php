<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a user's credit ledger. Kinds: grant (welcome credit), purchase (Buy credits), hold (the most a running
 * generation can cost, taken when it's submitted), release (that hold given back once the generation finishes) and
 * charge (what it actually cost). Unique per (generation, kind), so a generation can never be charged twice.
 */
#[Guarded(['id'])]
class CreditEntry extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['amount_nano' => 'integer'];
    }
}
