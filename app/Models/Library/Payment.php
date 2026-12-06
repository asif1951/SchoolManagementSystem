<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'lib_payments';

    protected $guarded = [];

    protected $casts = ['paid_on' => 'date:Y-m-d', 'amount' => 'float'];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function method()
    {
        return $this->belongsTo(Term::class, 'method_id');
    }

    public function term()
    {
        return $this->belongsTo(Term::class, 'term_id');
    }

    public function trade()
    {
        return $this->belongsTo(Trade::class);
    }
}
