<?php

namespace App\Models;

use App\Models\Hr\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stint of one teacher (an HR record) as class teacher of one class.
 * `ends_on` NULL means this is the current assignment; it is the only record of who that is.
 */
class ClassTeacherAssignment extends Model
{
    protected $fillable = ['class_id', 'teacher_id', 'starts_on', 'ends_on', 'assigned_by'];

    protected $casts = [
        'starts_on'  => 'date',
        'ends_on'    => 'date',
        'teacher_id' => 'integer',
    ];

    protected $with = ['teacher:id,name_en'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'teacher_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function getTeacherNameAttribute(): string
    {
        return (string) $this->teacher?->name_en;
    }

    public function scopeCurrent($query)
    {
        return $query->whereNull('ends_on');
    }
}
