<?php

namespace App\Models\Accounts;

use Illuminate\Database\Eloquent\Model;

/** A period of an account that may no longer be written to (a finalized bank reconciliation). */
class LedgerLock extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
}
