<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    protected $table = 'sms_batches';

    public $timestamps = false;

    protected $guarded = [];
}
