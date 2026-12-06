<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Log extends Model
{
    protected $table = 'sms_logs';

    public $timestamps = false;

    protected $guarded = [];
}
