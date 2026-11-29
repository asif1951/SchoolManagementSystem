<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class CommitteeMember extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['left_on' => 'date:Y-m-d'];

    public function position()
    {
        return $this->belongsTo(HrOption::class, 'position_id');
    }

    public function category()
    {
        return $this->belongsTo(HrOption::class, 'category_id');
    }
}
