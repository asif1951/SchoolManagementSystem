<?php

namespace App\Services;

use App\Models\WebsiteSetting;

/** The school's heading as printed at the top of every document. */
class TabulationBuilder
{
    /** The school's name, address and logo as printed at the top of every document. */
    public function school(): array
    {
        $setting = WebsiteSetting::first();

        return [
            'name'    => $setting?->school_name ?: config('app.name'),
            'address' => $setting?->address,
            'phone'   => $setting?->phone,
            'email'   => $setting?->email,
            'logo'    => $setting?->school_logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($setting->school_logo) ? $setting->school_logo : null,
            'color'   => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $setting?->print_color) ? $setting->print_color : '#1f3a5f',
        ];
    }
}
