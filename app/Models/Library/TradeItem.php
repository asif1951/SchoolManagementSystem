<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class TradeItem extends Model
{
    protected $table = 'lib_trade_items';

    public $timestamps = false;

    protected $guarded = [];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
