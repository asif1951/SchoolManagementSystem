<?php

namespace App\Models\Accounts;

use App\Models\Accounts\Concerns\LedgerRecord;
use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    use LedgerRecord;

    protected $guarded = ['id'];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2', 'account_id' => 'integer', 'student_id' => 'integer', 'employee_id' => 'integer'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
