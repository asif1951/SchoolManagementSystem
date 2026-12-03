<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// teacher and staff leave balances of the new year (they are also made the first time they are needed)
Artisan::command('hr:leave-balances {year?}', function (\App\Services\Hr\Balances $balances) {
    $year = (int) ($this->argument('year') ?: substr(\App\Services\AcademicCalendar::today(), 0, 4));
    $this->info($balances->ensure($year) . " leave balance(s) created for {$year}.");
})->purpose('Create the leave balances of a year');

\Illuminate\Support\Facades\Schedule::command('hr:leave-balances')->yearlyOn(1, 1, '00:30')->timezone('Asia/Dhaka');

// the month's fees of every chosen class, once automatic entry is switched on (Accounts → Fee Generation)
Artisan::command('fees:auto-generate', function (\App\Services\Fees\AutoGeneration $auto) {
    $r = $auto->run();
    $this->info($r === null ? 'Nothing to do: switched off or before the chosen day.' : ($r['error'] ?? "{$r['dues']} due(s) raised for {$r['month']}."));
})->purpose("Raise this month's monthly fees when automatic entry is on");

// every day, so a missed day is caught up; students already charged are skipped
\Illuminate\Support\Facades\Schedule::command('fees:auto-generate')->dailyAt('01:00')->timezone('Asia/Dhaka');

// a walk through the ledger rules on the real database; everything it writes is rolled back
Artisan::command('accounts:ledger-demo', function () {
    app(\App\Services\Accounts\LedgerDemo::class)->run($this);
})->purpose('Show the ledger rules working, leaving no data behind');
