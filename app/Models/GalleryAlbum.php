<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One album of the photo gallery: the photos of an event or an occasion. */
class GalleryAlbum extends Model
{
    protected $fillable = ['name'];

    public function photos(): HasMany
    {
        return $this->hasMany(Gallery::class, 'album_id');
    }

    /** the album of that name, made if it is new; no name is no album */
    public static function idFor(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : static::firstOrCreate(['name' => $name])->id;
    }
}
