<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One book a class reads in a session. On the website while it is published. */
class BookListItem extends Model
{
    protected $fillable = ['academic_year', 'class_name', 'title', 'subject', 'author', 'publisher', 'published'];

    protected $casts = ['published' => 'boolean'];
}
