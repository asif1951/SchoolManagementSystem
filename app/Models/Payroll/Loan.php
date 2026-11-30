<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;

/** An advance or loan to a teacher or member of staff. */
class Loan extends Model
{
    protected $table = 'staff_loans';

    protected $guarded = ['id'];

    protected $casts = ['employee_id' => 'integer', 'journal_entry_id' => 'integer', 'needs_president' => 'boolean', 'created_by' => 'integer'];

    public function auditLabel(): string
    {
        return ucfirst($this->type) . " {$this->amount} · {$this->date}";
    }
}
