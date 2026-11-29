<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class Meeting extends Model
{
    protected $table = 'committee_meetings';

    protected $guarded = ['id'];

    protected $hidden = ['document'];

    protected $casts = ['held_on' => 'date:Y-m-d'];
}
