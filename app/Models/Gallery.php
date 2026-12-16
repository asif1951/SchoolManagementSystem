<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gallery extends Model
{
    public function album()
    {
        return $this->belongsTo(GalleryAlbum::class, 'album_id');
    }

    protected $fillable = ['title', 'image', 'description', 'album_id'];
}