<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class Movement extends Model
{
    protected $table = 'lib_movements';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
