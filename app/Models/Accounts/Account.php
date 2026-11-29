<?php

namespace App\Models\Accounts;

use Illuminate\Database\Eloquent\Model;

/** One account of the chart of accounts. */
class Account extends Model
{
    /** type => whether its balance grows on the debit side */
    public const TYPES = ['asset' => true, 'liability' => false, 'equity' => false, 'income' => false, 'expense' => true];

    protected $guarded = ['id'];

    protected $casts = ['is_group' => 'boolean', 'is_active' => 'boolean'];

    public function debitNormal(): bool
    {
        return self::TYPES[$this->type];
    }
}
