<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    protected $table = 'lib_stocks';

    public $timestamps = false;

    protected $guarded = [];
}
