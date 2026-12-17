<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every picture of the public website is stored through here: shrunk to what a screen can show and written as a small
 * file at a quality the eye cannot tell from the original. Anything that is not a photo (PDF, SVG, GIF, icon) is stored
 * as it came.
 */
final class Picture
{
    private const MAX_SIDE = 1920;

    private const QUALITY = 86;

    /** a file bigger than this is encoded again, a little lighter, down to a floor the eye does not notice */
    private const TARGET_BYTES = 900 * 1024;

    private const MIN_QUALITY = 76;

    /** a picture already this small, in size and pixels, is not encoded a second time */
    private const SMALL_BYTES = 450 * 1024;

    public static function store(UploadedFile $file, string $directory, int $maxSide = self::MAX_SIDE, string $disk = 'public'): string
    {
        $path = $file->getRealPath();
        $info = @getimagesize($path);
        $type = $info[2] ?? null;

        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return $file->store($directory, $disk);
        }

        [$width, $height] = $info;
        $turn = $type === IMAGETYPE_JPEG && function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;

        // too many pixels to open in memory: keep the file rather than fail the upload
        if ($width * $height > 60_000_000 || (max($width, $height) <= $maxSide && $file->getSize() <= self::SMALL_BYTES && $turn === 1)) {
            return $file->store($directory, $disk);
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source) {
            return $file->store($directory, $disk);
        }

        // a phone writes a portrait photo sideways and notes how to turn it
        if ($angle = [3 => 180, 6 => -90, 8 => 90][$turn] ?? 0) {
            $source = imagerotate($source, $angle, 0);
            [$width, $height] = [imagesx($source), imagesy($source)];
        }

        $scale = min(1, $maxSide / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($w, $h);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        $webp = function_exists('imagewebp');
        $webp ? imagewebp($target, null, self::QUALITY) : ($type === IMAGETYPE_PNG ? imagepng($target, null, 8) : imagejpeg($target, null, self::QUALITY));
        $bytes = (string) ob_get_clean();

        for ($quality = self::QUALITY - 5; $webp && strlen($bytes) > self::TARGET_BYTES && $quality >= self::MIN_QUALITY; $quality -= 5) {
            ob_start();
            imagewebp($target, null, $quality);
            $bytes = (string) ob_get_clean();
        }

        $name = $directory . '/' . Str::random(32) . '.' . ($webp ? 'webp' : ($type === IMAGETYPE_PNG ? 'png' : 'jpg'));
        Storage::disk($disk)->put($name, $bytes);

        return $name;
    }

    public static function delete(string|array|null $paths): void
    {
        foreach ((array) $paths as $path) {
            $path && Storage::disk('public')->delete($path);
        }
    }
}
