<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['days_per_year' => 'float', 'is_paid' => 'boolean', 'needs_document' => 'boolean', 'carry_forward' => 'boolean', 'is_active' => 'boolean'];

    /** may this person take this type at all? */
    public function fits(Employee $e): bool
    {
        return in_array($this->applies_to, ['both', $e->kind], true) && ($this->gender === null || $this->gender === $e->gender);
    }
}
