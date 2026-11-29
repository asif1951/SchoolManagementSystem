<?php

namespace App\Models\Accounts;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    /** kind => [label, the type of cash account it must be linked to] */
    public const KINDS = ['cash' => ['Cash', 'cash'], 'bank_deposit' => ['Bank deposit', 'bank'], 'cheque' => ['Cheque', 'bank'], 'mobile_banking' => ['Mobile banking', 'wallet'], 'card' => ['Card', 'bank']];

    public const REFERENCES = ['none' => 'Nothing', 'transaction_id' => 'Transaction ID', 'cheque_number' => 'Cheque number'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'cash_account_id' => 'integer'];

    public function cashAccount()
    {
        return $this->belongsTo(CashAccount::class);
    }
}
