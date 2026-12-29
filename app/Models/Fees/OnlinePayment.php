<?php

namespace App\Models\Fees;

use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

/** One payment begun on the website, from leaving for the gateway to its receipt. */
class OnlinePayment extends Model
{
    public const STATUSES = ['started' => 'Not finished', 'checking' => 'Being confirmed', 'paid' => 'Paid', 'attention' => 'Needs attention', 'failed' => 'Failed',
        'cancelled' => 'Cancelled', 'expired' => 'Expired', 'refunded' => 'Refunded'];

    /** settled one way or the other: nothing the gateway says changes these */
    public const FINAL = ['paid', 'attention', 'refunded'];

    protected $guarded = ['id'];

    protected $casts = ['dues' => 'array', 'sandbox' => 'boolean', 'student_id' => 'integer', 'profile_id' => 'integer', 'fee_receipt_id' => 'integer',
        'next_check_at' => 'datetime', 'confirmed_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function receipt()
    {
        return $this->belongsTo(Receipt::class, 'fee_receipt_id');
    }

    public function auditLabel(): string
    {
        return "Online payment {$this->tran_id}";
    }
}
