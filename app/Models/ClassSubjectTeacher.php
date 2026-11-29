<?php

namespace App\Models;

use App\Models\Hr\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stint of one teacher (an HR record) teaching one subject in one class.
 * `ends_on` NULL means this is the current assignment.
 */
class ClassSubjectTeacher extends Model
{
    protected $fillable = ['class_id', 'subject_id', 'teacher_id', 'starts_on', 'ends_on', 'assigned_by'];

    protected $casts = [
        'starts_on'  => 'date',
        'ends_on'    => 'date',
        'subject_id' => 'integer',
        'teacher_id' => 'integer',
    ];

    /** the names are read in lists: loaded with the rows, never one query per row */
    protected $with = ['subjectModel:id,name', 'teacher:id,name_en'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subjectModel(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'teacher_id');
    }

    public function getSubjectAttribute(): string
    {
        return (string) $this->subjectModel?->name;
    }

    public function getTeacherNameAttribute(): string
    {
        return (string) $this->teacher?->name_en;
    }

    public function scopeCurrent($query)
    {
        return $query->whereNull('ends_on');
    }

    /** limit to a subject given by its name */
    public function scopeOfSubject($query, string $name)
    {
        return $query->whereIn('subject_id', Subject::query()->where('name', $name)->select('id'));
    }
}
