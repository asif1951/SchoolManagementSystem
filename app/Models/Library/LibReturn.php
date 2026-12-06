<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class LibReturn extends Model
{
    protected $table = 'lib_returns';

    protected $guarded = [];

    protected $casts = ['return_date' => 'date:Y-m-d'];

    public function trade()
    {
        return $this->belongsTo(Trade::class);
    }
}
