<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class ReturnItem extends Model
{
    protected $table = 'lib_return_items';

    public $timestamps = false;

    protected $guarded = [];
}
