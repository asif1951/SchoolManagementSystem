<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A class test of one class in one subject. */
class ClassTest extends Model
{
    protected $fillable = ['class_id', 'subject_id', 'teacher_id', 'title', 'date', 'full_marks', 'created_by'];

    protected $casts = ['date' => 'date:Y-m-d', 'full_marks' => 'float', 'published_at' => 'datetime', 'class_id' => 'integer', 'subject_id' => 'integer', 'teacher_id' => 'integer'];
}
