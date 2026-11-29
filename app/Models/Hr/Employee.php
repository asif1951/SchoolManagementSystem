<?php

namespace App\Models\Hr;

use App\Models\Subject;
use App\Models\User;
use App\Support\PersonId;
use Illuminate\Database\Eloquent\Model;

/** A teacher or a member of staff. Never deleted: people move between current and old by their status. */
class Employee extends Model
{
    public const LEFT = ['retired' => 'Retired', 'transferred' => 'Transferred', 'resigned' => 'Resigned'];

    /** only people with hr.salary see or change these */
    public const MONEY = ['pay_grade', 'basic_salary', 'mpo_amount', 'school_allowance', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no'];

    protected $guarded = ['id', 'uid'];

    protected $casts = ['education' => 'array', 'date_of_birth' => 'date:Y-m-d', 'joining_date' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        // the permanent 8-digit ID: shared with the login account of the same email when there is one
        static::creating(function (Employee $e) {
            if (blank($e->uid)) {
                $uid = $e->email ? User::where('email', $e->email)->value('uid') : null;
                $uid = $uid && static::where('uid', $uid)->exists() ? null : $uid;
                $e->uid = $uid ?: PersonId::next($e->kind === 'teacher' ? PersonId::TEACHER : PersonId::STAFF);
            }
        });
    }

    public function designation()
    {
        return $this->belongsTo(HrOption::class, 'designation_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class)->latest('id');
    }

    public function trainings()
    {
        return $this->hasMany(Training::class)->orderByDesc('starts_on');
    }

    public function auditLabel(): string
    {
        return "{$this->name_en} ({$this->uid})";
    }
}
