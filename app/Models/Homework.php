<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The homework of one class in one subject, given on one day. */
class Homework extends Model
{
    protected $table = 'homeworks';

    protected $fillable = ['date', 'class_id', 'subject_id', 'teacher_id', 'body', 'due_on', 'created_by'];

    protected $casts = ['date' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'class_id' => 'integer', 'subject_id' => 'integer', 'teacher_id' => 'integer'];
}
