<?php

namespace App\Support;

/**
 * Public URLs for assets that live directly under public/ (frame overlays,
 * business logo). They are served by the web server, so no controller route is
 * needed and no symlink is involved.
 */
final class PublicAsset
{
    public static function url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        return url($path);
    }
}
