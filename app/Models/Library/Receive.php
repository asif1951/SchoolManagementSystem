<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class Receive extends Model
{
    protected $table = 'lib_receives';

    public const SOURCES = ['government' => 'Government / board', 'donation' => 'Donation', 'purchase' => 'Bought by school', 'other' => 'Other'];

    protected $guarded = [];

    protected $casts = ['received_on' => 'date:Y-m-d'];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
