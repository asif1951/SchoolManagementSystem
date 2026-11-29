<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;

/** A cancellation or refund waiting for, or given, approval. */
class Request extends Model
{
    protected $table = 'fee_requests';

    protected $guarded = ['id'];

    protected $casts = ['requested_by' => 'integer', 'student_id' => 'integer', 'profile_id' => 'integer', 'fee_receipt_id' => 'integer', 'fee_receipt_item_id' => 'integer'];
}
