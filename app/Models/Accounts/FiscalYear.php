<?php

namespace App\Models\Accounts;

use Illuminate\Database\Eloquent\Model;

class FiscalYear extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean', 'closed_at' => 'datetime'];

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }
}
