<?php

namespace Database\Factories;

use App\Models\BoothSession;
use App\Models\Frame;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoothSession>
 */
class BoothSessionFactory extends Factory
{
    protected $model = BoothSession::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'photo_path' => 'sessions/'.now()->format('Y/m').'/'.fake()->uuid().'.jpg',
            'video_path' => null,
            'video_status' => 'none',
            'photo_mode' => 4,
            'frame_id' => Frame::factory(),
            'device_id' => 'web-kiosk-1',
            'expires_at' => now()->addDays(7),
            'photo_downloads' => 0,
            'video_downloads' => 0,
            'print_count' => 0,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
