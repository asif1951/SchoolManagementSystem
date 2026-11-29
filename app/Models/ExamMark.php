<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One mark: a student's score in one part of a subject in an exam. Written only through App\Services\Exams\Marks. */
class ExamMark extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['marks' => 'float'];
}
