<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;

/** An allowance or deduction. */
class Head extends Model
{
    protected $table = 'salary_heads';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'account_id' => 'integer'];

    public function account()
    {
        return $this->belongsTo(\App\Models\Accounts\Account::class);
    }
}
