<?php

namespace App\Models\IdCards;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One run of issuing. It keeps its own copy of the design. */
class CardBatch extends Model
{
    protected $table = 'id_card_batches';

    protected $fillable = ['type', 'design_id', 'design_name', 'layout', 'issue_date', 'valid_until', 'issued_by'];

    protected $casts = ['layout' => 'array', 'issue_date' => 'date', 'valid_until' => 'date'];

    public function cards()
    {
        return $this->hasMany(Card::class, 'batch_id')->orderBy('id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
