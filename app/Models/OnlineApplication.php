<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An admission application submitted through the public form. */
class OnlineApplication extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'application_no', 'kind', 'academic_year', 'class_name', 'class_id', 'roll_number', 'change_reason', 'name_en','name_bn', 'brn', 'dob', 'gender', 'religion', 'blood_group', 'father_name', 'mother_name',
        'guardian_name', 'guardian_mobile', 'guardian_relation', 'present_address', 'permanent_address', 'previous_school', 'status', 'decision_remark', 'decided_by',
        'decided_at', 'profile_id', 'enrollment_id', 'ip', 'submitted_at',
    ];

    protected $casts = ['dob' => 'date', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function profile()
    {
        return $this->belongsTo(StudentProfile::class, 'profile_id')->withTrashed();
    }

    /** the class the applicant chose (the office may place the child elsewhere) */
    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
