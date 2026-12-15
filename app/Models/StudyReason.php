<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** One "Why Study Here" point of the home page. */
class StudyReason extends Model
{
    public const MAX = 12;

    private const HOME_CACHE = 'home.reasons.v1';

    protected $fillable = ['text', 'position'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOME_CACHE));
        static::deleted(fn () => Cache::forget(self::HOME_CACHE));
    }

    /** the points in the order the office set, as plain lines */
    public static function forHome(): array
    {
        return Cache::remember(self::HOME_CACHE, 300, fn () => static::query()->orderBy('position')->orderBy('id')->pluck('text')->all());
    }

    public static function forgetHome(): void
    {
        Cache::forget(self::HOME_CACHE);
    }
}
