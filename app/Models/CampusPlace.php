<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One place of the campus tour: a classroom, the library, the playground… */
class CampusPlace extends Model
{
    public const CATEGORIES = ['Campus', 'Classroom', 'Laboratory', 'Library', 'Playground', 'Auditorium', 'Office', 'Hostel', 'Transport', 'Other'];

    protected $fillable = ['title', 'category', 'body', 'photos', 'video', 'position', 'published', 'created_by'];

    protected $casts = ['photos' => 'array', 'published' => 'boolean', 'position' => 'integer'];

    /** the video id in a YouTube address, or null when it is not one */
    public static function videoId(?string $address): ?string
    {
        $address = trim((string) $address);
        if (preg_match('~^[A-Za-z0-9_-]{11}$~', $address)) {
            return $address;
        }

        return preg_match('~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~', $address, $m) ? $m[1] : null;
    }
}
