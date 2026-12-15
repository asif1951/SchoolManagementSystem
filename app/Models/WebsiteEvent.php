<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteEvent extends Model
{
    protected $fillable = [
        'title',
        'event_date',
        'event_time',
        'location',
        'description',
        'event_image',
        'status',
    ];

    protected $casts = [
        'event_date' => 'date:Y-m-d',
        'event_time' => 'string',
    ];

    /** the home page's news row (events already held) and its Upcoming Events list */
    public const NEWS = 4;
    public const COMING = 10;

    protected static function booted(): void
    {
        $forget = fn () => cache()->forget(self::homeKey());

        static::saved($forget);
        static::deleted($forget);
    }

    /** one copy for each day: an event moves from Upcoming to News when its day is over */
    private static function homeKey(): string
    {
        return 'home.events.v1.'.now()->toDateString();
    }

    /** @return array{past: list<array>, upcoming: list<array>} */
    public static function forHome(): array
    {
        return cache()->remember(self::homeKey(), 300, function () {
            $today = now()->toDateString();
            $row = fn (self $e) => [
                'id' => $e->id, 'title' => $e->title, 'event_date' => $e->event_date?->toDateString(), 'event_time' => $e->event_time,
                'location' => $e->location, 'description' => $e->description, 'event_image' => $e->event_image,
            ];
            $columns = ['id', 'title', 'event_date', 'event_time', 'location', 'description', 'event_image'];

            return [
                'past' => static::query()->where('status', '!=', 'cancelled')->where('event_date', '<', $today)
                    ->orderByDesc('event_date')->orderByDesc('id')->limit(self::NEWS)->get($columns)->map($row)->all(),
                'upcoming' => static::query()->where('status', '!=', 'cancelled')->where('event_date', '>=', $today)
                    ->orderBy('event_date')->orderBy('id')->limit(self::COMING)->get($columns)->map($row)->all(),
            ];
        });
    }

    /**
     * Upcoming events — used on homepage.
     */
    public static function upcoming(int $limit = 3)
    {
        return static::whereIn('status', ['upcoming', 'ongoing'])
            ->where('event_date', '>=', now()->toDateString())
            ->orderBy('event_date', 'asc')
            ->limit($limit)
            ->get();
    }
}