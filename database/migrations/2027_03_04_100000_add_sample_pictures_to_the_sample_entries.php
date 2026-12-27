<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pictures for the "Sample:" entries, drawn here so that no other school's photo is ever taken for this school's.
 * Every one says SAMPLE PHOTO across it. An entry that already has a picture or a file is left alone; deleting or
 * replacing a sample in the admin panel removes its picture like any other.
 */
return new class extends Migration
{
    private const WIDTH = 1200;

    private const HEIGHT = 900;

    public function up(): void
    {
        if (app()->environment('testing') || ! function_exists('imagettftext') || ! function_exists('imagewebp')) {
            return;
        }

        foreach (DB::table('facility_items')->where('title', 'like', 'Sample: %')->get() as $item) {
            if (json_decode($item->photos ?? '[]', true)) {
                continue;
            }

            $photos = array_map(fn (int $n) => $this->draw("website/facilities/sample-{$item->id}-{$n}.webp", $item->kind, $item->title, $item->id + $n), [1, 2]);
            DB::table('facility_items')->where('id', $item->id)->update(['photos' => json_encode($photos)]);
        }

        foreach (DB::table('website_documents')->where('title', 'like', 'Sample: %')->whereNull('file')->get() as $document) {
            $file = $this->draw("website/documents/sample-{$document->id}.webp", $document->kind, $document->title, $document->id);
            DB::table('website_documents')->where('id', $document->id)->update(['file' => $file]);
        }
    }

    public function down(): void
    {
    }

    /** a plain scene in one of a few colours, with the page's name and "SAMPLE PHOTO" written large */
    private function draw(string $path, string $kind, string $title, int $turn): string
    {
        [$top, $bottom] = [
            [[11, 31, 72], [29, 68, 143]], [[6, 78, 59], [16, 140, 110]], [[76, 29, 149], [124, 82, 200]],
            [[120, 53, 15], [190, 108, 35]], [[19, 78, 94], [32, 130, 150]],
        ][$turn % 5];

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        for ($y = 0; $y < self::HEIGHT; $y++) {
            $at = $y / self::HEIGHT;
            $line = imagecolorallocate($image, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $at), $top, $bottom));
            imageline($image, 0, $y, self::WIDTH, $y, $line);
        }

        $soft = imagecolorallocatealpha($image, 255, 255, 255, 115);
        $gold = imagecolorallocate($image, 232, 185, 73);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefilledellipse($image, 1050, 120, 420, 420, $soft);
        imagefilledellipse($image, 110, 820, 520, 520, $soft);

        // a school building
        imagefilledpolygon($image, [430, 270, 600, 150, 770, 270], $gold);
        imagefilledrectangle($image, 450, 270, 750, 420, $white);
        $door = imagecolorallocate($image, ...$top);
        imagefilledrectangle($image, 570, 330, 630, 420, $door);
        foreach ([480, 660] as $x) {
            imagefilledrectangle($image, $x, 305, $x + 60, 360, $door);
        }

        $bold = public_path('fonts/NotoSansBengali-700.ttf');
        $this->centre($image, $bold, 62, 560, strtr(ucwords(str_replace('-', ' ', $kind)), ['Ict' => 'ICT', 'Mpo' => 'MPO']), $white);
        $this->centre($image, $bold, 30, 640, trim(str_replace('Sample:', '', $title)), $white);
        imagefilledrectangle($image, 540, 690, 660, 698, $gold);
        $this->centre($image, $bold, 44, 790, 'SAMPLE PHOTO', $gold);

        ob_start();
        imagewebp($image, null, 82);
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    private function centre(\GdImage $image, string $font, int $size, int $y, string $text, int $colour): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        imagettftext($image, $size, 0, (int) ((self::WIDTH - ($box[2] - $box[0])) / 2), $y, $colour, $font, $text);
    }
};
