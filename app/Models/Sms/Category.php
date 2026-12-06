<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'sms_categories';

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function templates()
    {
        return $this->hasMany(Template::class, 'category_id');
    }
}
