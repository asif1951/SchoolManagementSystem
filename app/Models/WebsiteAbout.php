<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteAbout extends Model
{
    /** a change is on the home page at once */
    protected static function booted(): void
    {
        $forget = function () {
            cache()->forget('home.about.v2');
            cache()->forget('website_about');
        };

        static::saved($forget);
        static::deleted($forget);
    }

    protected $fillable = [
        'about_title',
        'about_subtitle',
        'about_description',
        'about_image',
        'school_history',
        'history_image',
        'mission',
        'vision',
        'vision_image',
        'core_values',
    ];

    public static function current(): self
    {
        // "the first row", not "id 1": `id` is not mass-assignable, so an id lookup would make a new row on every call once the counter passes 1
        return static::query()->orderBy('id')->first() ?? static::create([])->fresh();
    }
}