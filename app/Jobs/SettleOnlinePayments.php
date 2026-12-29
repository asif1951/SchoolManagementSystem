<?php

namespace App\Jobs;

use App\Services\Fees\Online\Payments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Confirms online payments with the gateway and makes their receipts, batch after batch. One is enough for any number of
 * payments, so thousands of notices at once put a single job in the queue. It stops before a cron worker's minute ends;
 * the scheduler starts the next one while anything is left.
 */
class SettleOnlinePayments implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 85;

    /** a worker that died gives the place up after this long */
    public int $uniqueFor = 150;

    private const SECONDS = 40;

    private const BATCH = 40;

    public function handle(Payments $payments): void
    {
        $until = microtime(true) + self::SECONDS;

        while (microtime(true) < $until && ($batch = $payments->waiting(self::BATCH))->isNotEmpty()) {
            $payments->settle($batch);
        }
    }
}
