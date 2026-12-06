<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Rule extends Model
{
    protected $table = 'sms_rules';

    protected $guarded = [];

    protected $casts = ['settings' => 'array', 'is_active' => 'boolean', 'enabled_at' => 'datetime', 'last_run_at' => 'datetime'];

    public function template()
    {
        return $this->belongsTo(Template::class);
    }
}
