<?php

namespace App\Support;

/**
 * Canonical frame layout shared by web and iPad clients.
 */
final class FrameLayout
{
    /** @return array<string, mixed> */
    public static function default(): array
    {
        $slots = [];
        $slotWidth = 540;
        $slotHeight = 380;
        $radius = 12;

        for ($row = 0; $row < 4; $row++) {
            for ($col = 0; $col < 2; $col++) {
                $slots[] = [
                    'index' => ($row * 2) + $col,
                    'x' => ($col * 600) + 30,
                    'y' => 30 + ($row * 410),
                    'width' => $slotWidth,
                    'height' => $slotHeight,
                    'radius' => $radius,
                ];
            }
        }

        return [
            'canvas' => ['width' => 1200, 'height' => 1800, 'dpi' => 300],
            'paper' => ['width_in' => 4, 'height_in' => 6, 'unit' => 'inch'],
            'slots' => $slots,
            'footer' => ['x' => 0, 'y' => 1640, 'width' => 1200, 'height' => 160],
            'modes' => [
                '4' => [
                    'description' => '4 different photos fill left column rows 0-3; right column duplicates left.',
                    'source_rows' => [0, 1, 2, 3],
                    'duplicate_left_to_right' => true,
                ],
                '8' => [
                    'description' => '8 different photos, row-wise index = row * 2 + column.',
                    'source_rows' => [0, 1, 2, 3],
                    'duplicate_left_to_right' => false,
                ],
            ],
        ];
    }

    /** @return list<array{name:string,slug:string,overlay_path:string,thumb_path:?string,photo_mode:string,sort_order:int,is_active:bool,layout_json:array<string,mixed>}> */
    public static function frames(): array
    {
        $definitions = [
            ['name' => 'Classic Mono', 'slug' => 'classic-mono'],
            ['name' => 'Noir Gold', 'slug' => 'noir-gold'],
            ['name' => 'Pink Pop', 'slug' => 'pink-pop'],
            ['name' => 'Dreamy Pastel', 'slug' => 'dreamy-pastel'],
            ['name' => 'Retro Sunset', 'slug' => 'retro-sunset'],
            ['name' => 'Elegant Cream', 'slug' => 'elegant-cream'],
        ];

        return array_values(array_map(function (array $definition, int $index): array {
            $number = $index + 1;
            $slug = $definition['slug'];

            return [
                'name' => $definition['name'],
                'slug' => $slug,
                'overlay_path' => "frames/frame-{$number}-{$slug}.png",
                'thumb_path' => null,
                'photo_mode' => 'both',
                'sort_order' => $number,
                'is_active' => true,
                'layout_json' => self::default(),
            ];
        }, $definitions, array_keys($definitions)));
    }
}
