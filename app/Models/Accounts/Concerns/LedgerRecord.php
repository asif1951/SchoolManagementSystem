<?php

namespace App\Models\Accounts\Concerns;

use App\Services\Accounts\Posting;
use LogicException;

/**
 * Journal records are written by the Posting service and by nothing else, and are never deleted. Corrections are made
 * with reversal entries.
 */
trait LedgerRecord
{
    protected static function bootLedgerRecord(): void
    {
        static::saving(function () {
            Posting::writing() || throw new LogicException('The ledger is written only through App\\Services\\Accounts\\Posting.');
        });
        static::deleting(function () {
            throw new LogicException('Ledger records are never deleted. Reverse the entry instead.');
        });
    }
}
