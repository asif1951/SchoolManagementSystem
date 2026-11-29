<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

/** A leave application of a teacher or member of staff. Written only through App\Services\Hr\Leaves. */
class Leave extends Model
{
    protected $table = 'employee_leaves';

    protected $guarded = ['id'];

    protected $hidden = ['document'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'decided_at' => 'datetime', 'half_day' => 'boolean', 'days' => 'float'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function type()
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function substitute()
    {
        return $this->belongsTo(Employee::class, 'substitute_id');
    }

    public function applier()
    {
        return $this->belongsTo(\App\Models\User::class, 'applied_by');
    }

    public function auditLabel(): string
    {
        return "Leave {$this->starts_on?->toDateString()} – {$this->ends_on?->toDateString()}";
    }
}
