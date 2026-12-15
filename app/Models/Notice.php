<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Notice extends Model
{
    protected $fillable = [
        'title',
        'description',
        'notice_date',
        'publish_date',
        'attachment',
        'featured',
        'status',
    ];

    protected $casts = [
        'notice_date'  => 'date:Y-m-d',
        'publish_date' => 'date:Y-m-d',
        'featured'     => 'boolean',
    ];

    /** what the notice strip above the website's menu shows */
    public const TICKER_CACHE = 'public.latest_notices.v1';

    protected static function booted(): void
    {
        $forget = fn () => cache()->forget(self::TICKER_CACHE);

        static::saved($forget);
        static::deleted($forget);
    }

    public static function ticker(): array
    {
        return cache()->remember(self::TICKER_CACHE, 300, fn () => static::published()->latest('notice_date')->latest('id')->limit(8)
            ->get(['id', 'title', 'notice_date'])
            ->map(fn (self $n) => ['id' => $n->id, 'title' => $n->title, 'date' => $n->notice_date?->format('d M Y')])->all());
    }

    /** the first words of the text, for a list */
    public function excerpt(): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $this->description)), 140);
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeFeatured($query)
    {
        return $query->where('featured', true);
    }
}
