<?php

use App\Billing\Ledger;
use App\Models\User;
use App\Support\Nano;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// webhooks are the main way we hear about generations; this catches the ones whose webhooks never arrive
Schedule::command('generations:sync')->everyMinute()->withoutOverlapping();

Artisan::command('app:admin {email}', function (string $email) {
    $user = User::where('email', $email)->firstOrFail();
    $user->forceFill(['is_admin' => true])->save();
    $this->info("{$user->email} can now see the admin report.");
})->purpose('Give a user access to the admin report');

Artisan::command('app:credit {email} {dollars}', function (string $email, int $dollars, Ledger $ledger) {
    $ledger->add(User::where('email', $email)->firstOrFail(), Nano::dollars($dollars), 'grant', 'Added by an operator');
    $this->info("Added \${$dollars}.");
})->purpose('Give a user free credit');
