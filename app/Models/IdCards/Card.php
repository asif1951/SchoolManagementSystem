<?php

namespace App\Models\IdCards;

use Illuminate\Database\Eloquent\Model;

/** One issued ID card. Never deleted: a wrong or lost card is voided and a new one issued. */
class Card extends Model
{
    protected $table = 'id_cards';

    protected $fillable = ['batch_id', 'serial', 'type', 'person_id', 'person_name', 'person_code', 'person_detail', 'data', 'print_count', 'last_printed_at', 'voided_at', 'void_reason'];

    protected $casts = ['data' => 'array', 'last_printed_at' => 'datetime', 'voided_at' => 'datetime'];

    public function batch()
    {
        return $this->belongsTo(CardBatch::class, 'batch_id');
    }
}
