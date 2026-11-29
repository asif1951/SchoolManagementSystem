<?php

namespace App\Services\Hr;

use App\Services\StudentPhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * HR uploads. Photos go to the public disk (they are shown in lists); signatures, certificates and documents stay on
 * the private disk and are only ever sent through a controller that checks permission. Names are random.
 */
class Files
{
    public const DOCUMENT_RULES = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'];

    public function __construct(private StudentPhotoService $images)
    {
    }

    /** a square photo, checked from its bytes with the same rules as student photos */
    public function photo(UploadedFile $file, string $field = 'photo'): string
    {
        $px = (int) config('student.photo_size', 400);

        return $this->image($file, $field, 'public', 'hr/photos', fn ($image) => $image->cover($px, $px)->toWebp(82), 'webp');
    }

    public function signature(UploadedFile $file): string
    {
        return $this->image($file, 'signature', 'local', 'hr/signatures', fn ($image) => $image->scaleDown(600, 300)->toPng(), 'png');
    }

    private function image(UploadedFile $file, string $field, string $disk, string $dir, \Closure $make, string $extension): string
    {
        if ($problem = $this->images->problem($file->getRealPath(), $file->getClientOriginalName())) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        try {
            $bytes = $make((new ImageManager(new Driver()))->read($file->getRealPath()))->toString();
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => 'This image could not be processed.']);
        }

        $path = "{$dir}/" . Str::random(40) . ".{$extension}";
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    /** @return array{0:string,1:string} stored path and the name to download it as */
    public function document(UploadedFile $file): array
    {
        return [$file->store('hr/documents', 'local'), mb_substr(preg_replace('/[\x00-\x1F\/\\\\]+/u', ' ', $file->getClientOriginalName()), 0, 200)];
    }

    public function delete(?string $path, string $disk = 'local'): void
    {
        if ($path && str_starts_with($path, 'hr/')) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function download(?string $path, ?string $name)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $name ?: basename($path), ['X-Content-Type-Options' => 'nosniff']);
    }
}
