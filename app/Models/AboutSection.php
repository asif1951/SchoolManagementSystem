<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One section of the public About Us page: a heading, its writing and, if wanted, a photo. */
class AboutSection extends Model
{
    protected $fillable = ['title', 'body', 'photo', 'position', 'published', 'created_by'];

    protected $casts = ['published' => 'boolean', 'position' => 'integer'];
}
