<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One teaching permission or recognition letter. On the website while it is published. */
class RecognitionLetter extends Model
{
    protected $fillable = ['title', 'authority', 'memo_no', 'issued_on', 'file', 'published'];

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'published' => 'boolean',
    ];
}
