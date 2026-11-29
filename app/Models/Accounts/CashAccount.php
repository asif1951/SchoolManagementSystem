<?php

namespace App\Models\Accounts;

use Illuminate\Database\Eloquent\Model;

/** A cash box, bank account or mobile wallet; its money lives in the linked ledger account. */
class CashAccount extends Model
{
    public const TYPES = ['cash' => 'Cash', 'bank' => 'Bank account', 'wallet' => 'Mobile wallet'];

    public const WALLETS = ['bKash', 'Nagad', 'Rocket'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'account_id' => 'integer'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
