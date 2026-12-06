<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class Trade extends Model
{
    protected $table = 'lib_trades';

    protected $guarded = [];

    protected $casts = ['trade_date' => 'date:Y-m-d', 'subtotal' => 'float', 'discount' => 'float', 'total' => 'float', 'paid' => 'float', 'returned' => 'float'];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function items()
    {
        return $this->hasMany(TradeItem::class);
    }

    /** what is still to be paid (a sale: by the customer; a purchase: to the supplier) */
    public function getDueAttribute(): float
    {
        return round(max(0, $this->total - $this->returned - $this->paid), 2);
    }
}
