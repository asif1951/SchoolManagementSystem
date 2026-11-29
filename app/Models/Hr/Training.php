<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

/** One training one person received (teachers and staff share this table). */
class Training extends Model
{
    protected $table = 'hr_trainings';

    protected $guarded = ['id'];

    protected $hidden = ['certificate'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_master_trainer' => 'boolean'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
