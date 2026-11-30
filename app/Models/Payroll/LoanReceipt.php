<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;

/** Money returned on an advance or loan in cash or by bank. */
class LoanReceipt extends Model
{
    protected $table = 'staff_loan_receipts';

    protected $guarded = ['id'];

    protected $casts = ['reversed_at' => 'datetime', 'staff_loan_id' => 'integer', 'journal_entry_id' => 'integer'];
}
