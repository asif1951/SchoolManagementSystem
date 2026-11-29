<?php

namespace App\Models\Accounts;

use App\Models\Accounts\Concerns\LedgerRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One voucher: its lines always balance. */
class JournalEntry extends Model
{
    use LedgerRecord;

    /** voucher type => default number prefix */
    public const TYPES = ['fee' => 'FEE', 'income' => 'INC', 'expense' => 'EXP', 'contra' => 'CON', 'journal' => 'JV', 'salary' => 'SAL', 'asset' => 'AST', 'reversal' => 'REV', 'opening' => 'OPN'];

    /** the statuses whose lines count in balances: a reversed entry stays, cancelled out by its reversal */
    public const COUNTED = ['posted', 'reversed'];

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date:Y-m-d', 'posted_at' => 'datetime', 'fiscal_year_id' => 'integer'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function fiscalYear()
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function source()
    {
        return $this->morphTo();
    }

    /** the entry this one reverses */
    public function reverses()
    {
        return $this->belongsTo(self::class, 'reversed_entry_id');
    }

    /** the reversal of this entry */
    public function reversal()
    {
        return $this->hasOne(self::class, 'reversed_entry_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function auditLabel(): string
    {
        return ($this->voucher_no ?: ucfirst($this->voucher_type) . ' ' . $this->status) . ' · ' . $this->date?->toDateString();
    }
}
