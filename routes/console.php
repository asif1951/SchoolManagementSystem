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
