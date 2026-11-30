<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'salary_payments';

    protected $guarded = ['id'];

    protected $casts = ['reversed_at' => 'datetime', 'salary_sheet_id' => 'integer', 'journal_entry_id' => 'integer'];
}
