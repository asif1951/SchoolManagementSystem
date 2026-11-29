<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class EmployeeDocument extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path'];
}
