<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'sms_templates';

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
