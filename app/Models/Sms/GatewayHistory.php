<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class GatewayHistory extends Model
{
    protected $table = 'sms_gateway_history';

    public $timestamps = false;

    protected $guarded = [];
}
