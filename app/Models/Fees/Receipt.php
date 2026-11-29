<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;
use App\Models\Accounts\JournalEntry;
use App\Models\Student;
use App\Models\User;
use LogicException;

/** A money receipt. It is never deleted; it is cancelled through approval, and stays visible. */
class Receipt extends Model
{
    protected $table = 'fee_receipts';

    protected $guarded = ['id'];

    protected $casts = ['snapshot' => 'array', 'printed_at' => 'datetime', 'student_id' => 'integer', 'profile_id' => 'integer'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Receipts are never deleted. Cancel them instead.'));
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function auditLabel(): string
    {
        return "Receipt {$this->receipt_no}";
    }
}
