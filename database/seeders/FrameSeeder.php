<?php

namespace Database\Seeders;

use App\Models\Frame;
use App\Support\FrameLayout;
use Illuminate\Database\Seeder;

class FrameSeeder extends Seeder
{
    public function run(): void
    {
        foreach (FrameLayout::frames() as $frame) {
            Frame::query()->updateOrCreate(
                ['slug' => $frame['slug']],
                $frame,
            );
        }
    }
}
