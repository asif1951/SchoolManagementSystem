<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;

class Waiver extends Model
{
    protected $table = 'fee_waivers';

    protected $guarded = ['id'];

    protected $casts = ['requested_by' => 'integer', 'student_id' => 'integer', 'profile_id' => 'integer'];
}
