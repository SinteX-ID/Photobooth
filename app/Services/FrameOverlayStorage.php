<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores admin-uploaded frame overlays under public/frames.
 *
 * The PNG is re-encoded with GD (alpha preserved) and given a generated name,
 * so nothing the browser sent is ever served byte-for-byte.
 */
class FrameOverlayStorage
{
    /** Directory inside the public disk. */
    public const DIRECTORY = 'frames';

    public function store(UploadedFile $file, string $name): string
    {
        $contents = file_get_contents($file->getRealPath());
        $image = $contents !== false ? @imagecreatefromstring($contents) : false;

        if ($image === false) {
            throw ValidationException::withMessages([
                'overlay' => 'File overlay tidak dapat dibaca.',
            ]);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        imagepng($image, null, 6);
        $png = ob_get_clean();

        imagedestroy($image);

        if (! is_string($png) || $png === '') {
            throw ValidationException::withMessages([
                'overlay' => 'Overlay gagal diproses.',
            ]);
        }

        $base = Str::limit(Str::slug($name) ?: 'frame', 40, '');
        $path = self::DIRECTORY.'/'.$base.'-'.Str::lower(Str::random(6)).'.png';

        if (! Storage::disk('public')->put($path, $png)) {
            throw ValidationException::withMessages([
                'overlay' => 'Overlay gagal disimpan. Pastikan folder public/frames dapat ditulis oleh server.',
            ]);
        }

        return $path;
    }

    /**
     * Only paths inside the managed directory can ever be deleted, so a bad
     * database value cannot remove unrelated public files.
     */
    public function delete(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
