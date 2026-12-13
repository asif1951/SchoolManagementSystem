<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebsiteSetting extends Model
{
    use HasFactory;

    /** Saving or deleting the settings clears the copy the whole site reads from (homepage, login, admin layout). */
    protected static function booted(): void
    {
        $forget = fn () => cache()->forget('website_settings');

        static::saved($forget);
        static::deleted($forget);
    }

    protected $fillable = [
        // School Info
        'school_name',
        'school_name_bn',
        'school_motto',
        'established_year',
        'eiin',
        'institution_code',
        'short_description',
        'school_logo',
        'print_color',
        'favicon',

        // Contact
        'phone',
        'alternative_phone',
        'email',
        'address',
        'office_hours',
        'google_maps_url',

        // Social
        'facebook_url',
        'youtube_url',
        'instagram_url',
        'linkedin_url',

        // Footer
        'footer_description',
        'footer_copyright',
    ];

    /**
     * Always return a single settings row.
     */
    /**
     * The school's one settings row (made on first use). Looked up as "the first row" rather than
     * "id 1": `id` cannot be mass-assigned, so an id-1 lookup creates a fresh row on every call as
     * soon as the table's counter has moved past 1.
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? static::create([])->fresh();
    }
}