<?php

namespace App\Console\Commands;

use App\Support\FrameLayout;
use Illuminate\Console\Command;

class GenerateFramePlaceholders extends Command
{
    /** @var string */
    protected $signature = 'frames:placeholders {--force : Regenerate even if files exist}';

    /** @var string */
    protected $description = 'Generate simple placeholder frame overlay PNGs (transparent slot holes) for missing frames.';

    public function handle(): int
    {
        if (! extension_loaded('gd')) {
            $this->error('The GD extension is required to generate frame placeholders.');

            return self::FAILURE;
        }

        $frames = FrameLayout::frames();
        $layout = FrameLayout::default();
        $canvas = $layout['canvas'];
        $slots = $layout['slots'];
        $footer = $layout['footer'];

        $created = 0;
        $skipped = 0;

        foreach ($frames as $index => $frame) {
            $relativePath = $frame['overlay_path'];
            $fullPath = public_path($relativePath);
            $directory = dirname($fullPath);

            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            if (is_file($fullPath) && ! $this->option('force')) {
                $this->line("skip  {$relativePath}");
                $skipped++;

                continue;
            }

            $image = imagecreatetruecolor($canvas['width'], $canvas['height']);
            if ($image === false) {
                $this->error('Failed to create GD image canvas.');

                return self::FAILURE;
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);
            $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefill($image, 0, 0, $transparent);
            imagealphablending($image, true);

            $palette = $this->paletteForIndex($index);
            $frameColor = $this->allocate($image, $palette['frame']);
            $frameAccent = $this->allocate($image, $palette['accent']);
            $footerColor = $this->allocate($image, $palette['footer']);
            $textColor = $this->allocate($image, [255, 255, 255]);

            // Frame border/background.
            imagefilledrectangle($image, 0, 0, $canvas['width'] - 1, $canvas['height'] - 1, $frameColor);

            // Inner panel.
            $innerMargin = 18;
            imagefilledrectangle($image, $innerMargin, $innerMargin, $canvas['width'] - 1 - $innerMargin, $canvas['height'] - 1 - $innerMargin, $frameAccent);

            // Footer area.
            imagefilledrectangle(
                $image,
                $footer['x'],
                $footer['y'],
                $footer['x'] + $footer['width'] - 1,
                $footer['y'] + $footer['height'] - 1,
                $footerColor
            );

            // Slot holes (transparent).
            foreach ($slots as $slot) {
                $this->clearRoundedRectangle(
                    $image,
                    (int) $slot['x'],
                    (int) $slot['y'],
                    (int) $slot['width'],
                    (int) $slot['height'],
                    (int) $slot['radius']
                );

                // Subtle slot border.
                $borderColor = $this->allocate($image, $palette['border']);
                $this->drawRoundedRectangle(
                    $image,
                    (int) $slot['x'],
                    (int) $slot['y'],
                    (int) $slot['width'],
                    (int) $slot['height'],
                    (int) $slot['radius'],
                    $borderColor
                );
            }

            // Simple label.
            $label = strtoupper($frame['name']);
            $font = 5;
            $textWidth = imagefontwidth($font) * strlen($label);
            $textX = (int) (($canvas['width'] - $textWidth) / 2);
            $textY = $footer['y'] + 58;
            imagestring($image, $font, $textX, $textY, $label, $textColor);

            imagestring($image, 3, 48, $footer['y'] + 108, 'PHOTOBOOTH', $textColor);

            imagepng($image, $fullPath);
            imagedestroy($image);

            $this->info("make  {$relativePath}");
            $created++;
        }

        $this->newLine();
        $this->line("Created: {$created}, skipped: {$skipped}");

        return self::SUCCESS;
    }

    /** @param array{0:int,1:int,2:int} $rgb */
    private function allocate(\GdImage $image, array $rgb): int
    {
        $color = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);

        if ($color === false) {
            throw new \RuntimeException('Failed to allocate GD color.');
        }

        return $color;
    }

    /**
     * @return array{frame:array{0:int,1:int,2:int},accent:array{0:int,1:int,2:int},footer:array{0:int,1:int,2:int},border:array{0:int,1:int,2:int}}
     */
    private function paletteForIndex(int $index): array
    {
        $palettes = [
            ['frame' => [32, 32, 36], 'accent' => [48, 48, 54], 'footer' => [20, 20, 22], 'border' => [220, 220, 220]],
            ['frame' => [22, 20, 18], 'accent' => [42, 36, 28], 'footer' => [15, 13, 10], 'border' => [212, 175, 95]],
            ['frame' => [58, 18, 42], 'accent' => [88, 30, 64], 'footer' => [40, 10, 30], 'border' => [255, 140, 190]],
            ['frame' => [70, 62, 96], 'accent' => [98, 88, 128], 'footer' => [54, 48, 78], 'border' => [236, 226, 255]],
            ['frame' => [78, 36, 28], 'accent' => [112, 58, 40], 'footer' => [54, 24, 20], 'border' => [255, 196, 140]],
            ['frame' => [92, 82, 70], 'accent' => [126, 114, 98], 'footer' => [72, 64, 54], 'border' => [246, 236, 220]],
        ];

        return $palettes[$index % count($palettes)];
    }

    private function clearRoundedRectangle(\GdImage $image, int $x, int $y, int $width, int $height, int $radius): void
    {
        $radius = max(0, min($radius, intdiv(min($width, $height), 2)));
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        if ($transparent === false) {
            return;
        }

        imagealphablending($image, false);

        // Center and edge rectangles.
        imagefilledrectangle($image, $x + $radius, $y, $x + $width - $radius - 1, $y + $height - 1, $transparent);
        imagefilledrectangle($image, $x, $y + $radius, $x + $width - 1, $y + $height - $radius - 1, $transparent);

        // Corners.
        $diameter = $radius * 2;
        if ($diameter > 0) {
            imagefilledellipse($image, $x + $radius, $y + $radius, $diameter, $diameter, $transparent);
            imagefilledellipse($image, $x + $width - $radius - 1, $y + $radius, $diameter, $diameter, $transparent);
            imagefilledellipse($image, $x + $radius, $y + $height - $radius - 1, $diameter, $diameter, $transparent);
            imagefilledellipse($image, $x + $width - $radius - 1, $y + $height - $radius - 1, $diameter, $diameter, $transparent);
        }

        imagealphablending($image, true);
    }

    private function drawRoundedRectangle(\GdImage $image, int $x, int $y, int $width, int $height, int $radius, int $color): void
    {
        $radius = max(0, min($radius, intdiv(min($width, $height), 2)));
        $right = $x + $width - 1;
        $bottom = $y + $height - 1;

        // Straight edges.
        imageline($image, $x + $radius, $y, $right - $radius, $y, $color);
        imageline($image, $x + $radius, $bottom, $right - $radius, $bottom, $color);
        imageline($image, $x, $y + $radius, $x, $bottom - $radius, $color);
        imageline($image, $right, $y + $radius, $right, $bottom - $radius, $color);

        $diameter = $radius * 2;
        if ($diameter > 0) {
            imagearc($image, $x + $radius, $y + $radius, $diameter, $diameter, 180, 270, $color);
            imagearc($image, $right - $radius, $y + $radius, $diameter, $diameter, 270, 360, $color);
            imagearc($image, $x + $radius, $bottom - $radius, $diameter, $diameter, 90, 180, $color);
            imagearc($image, $right - $radius, $bottom - $radius, $diameter, $diameter, 0, 90, $color);
        }
    }
}
