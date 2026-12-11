<?php

namespace Database\Factories;

use App\Models\Frame;
use App\Support\FrameLayout;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Frame>
 */
class FrameFactory extends Factory
{
    protected $model = Frame::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);
        $slug = Str::slug($name);

        return [
            'name' => Str::title($name),
            'slug' => $slug,
            'overlay_path' => 'frames/'.$slug.'.png',
            'thumb_path' => null,
            'layout_json' => FrameLayout::default(),
            'photo_mode' => 'both',
            'sort_order' => fake()->numberBetween(1, 20),
            'is_active' => true,
        ];
    }
}
