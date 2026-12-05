<?php

namespace App\Models\Certificates;

use Illuminate\Database\Eloquent\Model;

class Type extends Model
{
    protected $table = 'cert_types';

    public const AUDIENCES = ['student' => 'Students', 'teacher' => 'Teachers', 'staff' => 'Staff', 'other' => 'Anyone (typed names)'];

    protected $fillable = ['name', 'code', 'audience', 'title', 'body', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function templates()
    {
        return $this->hasMany(Template::class, 'type_id');
    }

    public function issues()
    {
        return $this->hasMany(Issue::class, 'type_id');
    }
}
