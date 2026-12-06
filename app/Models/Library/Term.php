<?php

namespace App\Models\Library;

use Illuminate\Database\Eloquent\Model;

/** One configurable word of the library: a book category or type, an income or expense head, a payment method. */
class Term extends Model
{
    protected $table = 'lib_terms';

    public const KINDS = ['category' => 'Book categories', 'type' => 'Book types', 'income' => 'Income heads', 'expense' => 'Expense heads', 'method' => 'Payment methods'];

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];
}
