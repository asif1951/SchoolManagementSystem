<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The Bangla of one line of the public website; `manual` marks what the office wrote or corrected. */
class Translation extends Model
{
    protected $fillable = ['hash', 'source', 'bn', 'manual', 'tries', 'tried_at'];

    protected $casts = ['manual' => 'boolean', 'tries' => 'integer', 'tried_at' => 'datetime'];
}
