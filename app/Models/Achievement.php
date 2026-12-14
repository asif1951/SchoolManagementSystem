<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** One achievement of the school. */
class Achievement extends Model
{
    public const HOME_CACHE = 'home.achievements.v1';

    protected $fillable = ['title', 'date', 'body', 'photos', 'published', 'created_by'];

    protected $casts = ['date' => 'date:Y-m-d', 'photos' => 'array', 'published' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOME_CACHE));
        static::deleted(fn () => Cache::forget(self::HOME_CACHE));
    }

    /** what a card of the public website shows */
    public function card(): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'date' => $this->date->toDateString(),
            // the marks for bold text and tables are not part of the words
            'excerpt' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', str_replace(['**', '|'], ['', ' '], (string) $this->body))), 220),
            'cover' => $this->photos[0] ?? null, 'count' => count($this->photos ?? []),
        ];
    }

    public static function latestForHome(): array
    {
        return Cache::remember(self::HOME_CACHE, 300, fn () => static::query()->where('published', true)
            ->orderByDesc('date')->orderByDesc('id')->limit(3)->get()->map->card()->all());
    }
}
