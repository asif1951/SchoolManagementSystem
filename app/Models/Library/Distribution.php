<?php

namespace App\Models\Library;

use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

class Distribution extends Model
{
    protected $table = 'lib_distributions';

    public const STATUSES = ['issued' => 'With student', 'returned' => 'Returned', 'damaged' => 'Damaged', 'lost' => 'Lost'];

    protected $guarded = [];

    protected $casts = ['given_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d'];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
