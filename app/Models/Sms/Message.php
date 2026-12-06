<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'sms_messages';

    public const STATUSES = ['scheduled' => 'Scheduled', 'pending' => 'Waiting to send', 'sending' => 'Sending', 'sent' => 'Accepted by gateway', 'delivered' => 'Delivered', 'failed' => 'Failed'];

    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'queued_at' => 'datetime', 'next_attempt_at' => 'datetime', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'cost' => 'float'];

    public function gateway()
    {
        return $this->belongsTo(Gateway::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function template()
    {
        return $this->belongsTo(Template::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
