<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;
use App\Models\Accounts\Account;

class Head extends Model
{
    public const FREQUENCIES = ['monthly' => 'Monthly', 'one_time' => 'One time', 'yearly' => 'Yearly', 'per_exam' => 'Per exam', 'custom' => 'Custom'];

    protected $table = 'fee_heads';

    protected $guarded = ['id'];

    protected $casts = ['refundable' => 'boolean', 'is_active' => 'boolean', 'account_id' => 'integer'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
