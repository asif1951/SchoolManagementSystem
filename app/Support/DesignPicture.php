<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/** A logo, signature, seal or background for a card or certificate. It is re-drawn as PNG, so only real pictures are kept. */
final class DesignPicture
{
    private const MAX_PIXELS = 36_000_000;

    /** @return string the path on the public disk */
    public static function store(Request $request): string
    {
        $request->validate(['image' => ['required', 'file', 'max:4096', 'mimetypes:image/jpeg,image/png,image/webp']]);

        $path = $request->file('image')->getRealPath();
        $size = @getimagesize($path);

        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['image' => 'This picture cannot be used; please choose a smaller one.']);
        }

        try {
            $png = (new ImageManager(new Driver()))->read($path)->scaleDown(2000, 2000)->toPng()->toString();
        } catch (Throwable) {
            throw ValidationException::withMessages(['image' => 'This picture could not be read.']);
        }

        // both designers keep their pictures in the one folder the layout check accepts
        $stored = 'idcards/' . Str::random(40) . '.png';
        Storage::disk('public')->put($stored, $png);

        return $stored;
    }
}
