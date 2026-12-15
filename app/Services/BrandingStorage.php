<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores the business logo shown on the booth welcome screen.
 *
 * The upload is re-encoded to a PNG with transparency preserved and scaled
 * down to a sane width, then written under public/branding.
 */
class BrandingStorage
{
    /** Directory inside the public disk. */
    public const DIRECTORY = 'branding';

    /** Logos are never stored wider than this (the booth renders it ~30px tall). */
    private const MAX_WIDTH = 600;

    public function store(UploadedFile $file): string
    {
        $contents = file_get_contents($file->getRealPath());
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if ($source === false) {
            throw ValidationException::withMessages([
                'logo' => 'Logo tidak dapat dibaca. Coba file lain.',
            ]);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = $width > self::MAX_WIDTH ? self::MAX_WIDTH / $width : 1.0;
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            imagedestroy($source);

            throw ValidationException::withMessages([
                'logo' => 'Logo gagal diproses.',
            ]);
        }

        // Keep transparency: start from a fully transparent canvas.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagealphablending($canvas, false);

        ob_start();
        imagepng($canvas, null, 6);
        $png = ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        if (! is_string($png) || $png === '') {
            throw ValidationException::withMessages([
                'logo' => 'Logo gagal diproses.',
            ]);
        }

        $path = self::DIRECTORY.'/logo-'.Str::lower(Str::random(10)).'.png';

        if (! Storage::disk('public')->put($path, $png)) {
            throw ValidationException::withMessages([
                'logo' => 'Logo gagal disimpan. Pastikan folder public/branding dapat ditulis oleh server.',
            ]);
        }

        return $path;
    }

    /**
     * Only paths inside the managed directory can ever be deleted.
     */
    public function delete(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
