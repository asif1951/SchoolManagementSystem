<?php

namespace App\Models\Certificates;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    protected $table = 'cert_deliveries';

    public const UPDATED_AT = null;

    protected $fillable = ['issue_id', 'status', 'method', 'recipient', 'note', 'user_id'];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
