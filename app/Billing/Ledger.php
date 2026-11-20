<?php

namespace App\Billing;

use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a user's credit goes through here: a ledger row plus the same change to users.balance_nano, in one
 * transaction. The balance is what the user can spend now, so the maximum a running generation could cost is held
 * (taken off) when it's submitted and swapped for the real charge when it finishes.
 */
class Ledger
{
    public function add(User $user, int $nano, string $kind, ?string $note = null): void
    {
        DB::transaction(fn () => $this->post($user->id, null, $kind, $nano, $note));
    }

    /** Called inside the transaction that creates the generation, with the user's row locked. */
    public function hold(Generation $generation): void
    {
        $this->post($generation->user_id, $generation->id, 'hold', -$generation->estimate_max_nano, 'Held while generating');
    }

    /** Succeeded: give back the hold and take the real charge. Called once, inside Sync's locked transaction. */
    public function settle(Generation $generation): void
    {
        $this->post($generation->user_id, $generation->id, 'release', $generation->estimate_max_nano, 'Hold released');
        $this->post($generation->user_id, $generation->id, 'charge', -$generation->charge_nano, 'Generation');
    }

    /** Failed: give back the hold. Failed generations cost nothing. */
    public function release(Generation $generation): void
    {
        $this->post($generation->user_id, $generation->id, 'release', $generation->estimate_max_nano, 'Hold released (failed, not charged)');
    }

    private function post(int $userId, ?int $generationId, string $kind, int $nano, ?string $note): void
    {
        // the unique (generation_id, kind) index turns any second charge for a generation into an error, rolling it back
        CreditEntry::create(['user_id' => $userId, 'generation_id' => $generationId, 'kind' => $kind, 'amount_nano' => $nano, 'note' => $note]);
        User::whereKey($userId)->increment('balance_nano', $nano);
    }
}
