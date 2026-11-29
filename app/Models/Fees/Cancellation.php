<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;

/** A request to cancel wrongly raised dues. */
class Cancellation extends Model
{
    protected $table = 'fee_cancellations';

    protected $guarded = ['id'];

    protected $casts = ['requested_by' => 'integer', 'dues' => 'integer'];

    public function auditLabel(): string
    {
        return "Due cancellation: {$this->title}";
    }
}
