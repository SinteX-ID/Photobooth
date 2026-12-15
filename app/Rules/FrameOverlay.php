<?php

namespace App\Rules;

use App\Support\FrameLayout;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A frame overlay must be a PNG of exactly 1200x1800 with a fully transparent
 * hole in the centre of each of the 8 standard slots. Everything is checked
 * with GD because the host has no image tooling beyond it.
 */
class FrameOverlay implements ValidationRule
{
    public const WIDTH = 1200;

    public const HEIGHT = 1800;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('Overlay gagal diunggah. Coba pilih file lagi.');

            return;
        }

        $contents = file_get_contents($value->getRealPath());
        $image = $contents !== false ? @imagecreatefromstring($contents) : false;

        if ($image === false) {
            $fail('File overlay tidak dapat dibaca sebagai gambar PNG.');

            return;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width !== self::WIDTH || $height !== self::HEIGHT) {
            imagedestroy($image);

            $fail(sprintf(
                'Overlay harus berukuran tepat %dx%d piksel (file ini %dx%d).',
                self::WIDTH,
                self::HEIGHT,
                $width,
                $height,
            ));

            return;
        }

        $opaqueSlots = $this->opaqueSlotNumbers($image);

        imagedestroy($image);

        if ($opaqueSlots !== []) {
            $fail(sprintf(
                'Titik tengah slot %s tidak transparan. Setiap slot harus punya lubang transparan tepat di tengahnya.',
                implode(', ', $opaqueSlots),
            ));
        }
    }

    /**
     * 1-based slot numbers whose centre pixel is not fully transparent.
     *
     * @return list<int>
     */
    private function opaqueSlotNumbers(\GdImage $image): array
    {
        $opaque = [];

        foreach (FrameLayout::default()['slots'] as $slot) {
            $x = (int) ($slot['x'] + ($slot['width'] / 2));
            $y = (int) ($slot['y'] + ($slot['height'] / 2));
            $color = imagecolorat($image, $x, $y);

            if ($color === false) {
                $opaque[] = $slot['index'] + 1;

                continue;
            }

            // imagecolorsforindex() reports alpha as 0 (opaque) to 127
            // (transparent) regardless of PHP's raw colour bit layout.
            $alpha = imagecolorsforindex($image, $color)['alpha'] ?? 0;

            if ($alpha < 127) {
                $opaque[] = $slot['index'] + 1;
            }
        }

        return $opaque;
    }
}
