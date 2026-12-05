<?php

namespace App\Models\Certificates;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'cert_templates';

    protected $fillable = ['type_id', 'name', 'layout', 'is_default', 'created_by'];

    protected $casts = ['layout' => 'array', 'is_default' => 'boolean', 'type_id' => 'integer'];

    public function type()
    {
        return $this->belongsTo(Type::class, 'type_id');
    }
}
