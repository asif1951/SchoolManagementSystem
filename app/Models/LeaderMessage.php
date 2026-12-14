<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** What one of the school's leaders says on the website. */
class LeaderMessage extends Model
{
    public const CHAIRMAN = 'chairman';

    private const HOME_CACHE = 'home.chairman.v1';

    protected $fillable = ['role', 'name', 'designation', 'photo', 'message'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOME_CACHE));
        static::deleted(fn () => Cache::forget(self::HOME_CACHE));
    }

    /** the short form the home page shows, or null while nothing is written */
    public static function chairmanForHome(): ?array
    {
        // an empty array is remembered too, so a school without a message does not ask every time
        return Cache::remember(self::HOME_CACHE, 300, function () {
            $m = static::query()->where('role', self::CHAIRMAN)->first();

            return $m ? [
                'name' => $m->name, 'photo' => $m->photo,
                'excerpt' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', str_replace(['**', '|'], ['', ' '], (string) $m->message))), 110),
            ] : [];
        }) ?: null;
    }
}
