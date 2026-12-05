<?php

namespace App\Models\Certificates;

use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    protected $table = 'cert_batches';

    protected $fillable = ['type_id', 'template_name', 'layout', 'issue_date', 'issued_by'];

    protected $casts = ['layout' => 'array', 'issue_date' => 'date'];

    public function type()
    {
        return $this->belongsTo(Type::class, 'type_id');
    }

    public function issues()
    {
        return $this->hasMany(Issue::class, 'batch_id')->orderBy('id');
    }

    public function issuer()
    {
        return $this->belongsTo(\App\Models\User::class, 'issued_by');
    }
}
