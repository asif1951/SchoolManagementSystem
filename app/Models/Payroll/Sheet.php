<?php

namespace App\Models\Payroll;

use Illuminate\Database\Eloquent\Model;

class Sheet extends Model
{
    protected $table = 'salary_sheets';

    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime', 'journal_entry_id' => 'integer', 'submitted_by' => 'integer'];

    public function auditLabel(): string
    {
        return $this->title;
    }
}
