<?php

namespace App\Models\Library;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $table = 'lib_books';

    protected $guarded = [];

    protected $casts = ['in_school' => 'boolean', 'in_business' => 'boolean', 'is_active' => 'boolean', 'is_public' => 'boolean', 'purchase_price' => 'float', 'sale_price' => 'float'];

    public function category()
    {
        return $this->belongsTo(Term::class, 'category_id');
    }

    public function type()
    {
        return $this->belongsTo(Term::class, 'type_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    /** the stock column of one library, for a list: Book::withStock('school') */
    public function scopeWithStock($q, string $scope)
    {
        return $q->addSelect('lib_books.*')->addSelect(['stock' => Stock::select('qty')->whereColumn('book_id', 'lib_books.id')->where('scope', $scope)->limit(1)]);
    }
}
