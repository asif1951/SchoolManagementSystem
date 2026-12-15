<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** What one of the school's leaders says on the website. */
class LeaderMessage extends Model
{
    public const CHAIRMAN = 'chairman';
    public const PRINCIPAL = 'principal';

    /** the leaders the website has a page for: role => who, page title, public address, office screen */
    public const KINDS = [
        self::CHAIRMAN => ['person' => 'Chairman', 'title' => 'Honorable Chairman', 'url' => '/honorable-chairman', 'edit' => '/website-management/chairman'],
        self::PRINCIPAL => ['person' => 'Principal', 'title' => 'Our Principal', 'url' => '/our-principal', 'edit' => '/website-management/principal'],
    ];

    private const HOME_CACHE = 'home.leaders.v1';

    protected $fillable = ['role', 'name', 'designation', 'photo', 'message'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOME_CACHE));
        static::deleted(fn () => Cache::forget(self::HOME_CACHE));
    }

    /** the short form the home page shows for each leader written so far, by role */
    public static function forHome(): array
    {
        // an empty array is remembered too, so a school without a message does not ask every time
        return Cache::remember(self::HOME_CACHE, 300, fn () => static::query()->whereIn('role', array_keys(self::KINDS))->get()
            ->mapWithKeys(fn ($m) => [$m->role => [
                'name' => $m->name, 'photo' => $m->photo,
                'excerpt' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', str_replace(['**', '|'], ['', ' '], (string) $m->message))), 110),
            ]])->all());
    }
}
