<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\Frame;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_frames_and_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('frames', 6);
        $this->assertDatabaseCount('settings', 12);

        $frame = Frame::query()->where('slug', 'classic-mono')->firstOrFail();
        $this->assertSame('Classic Mono', $frame->name);
        $this->assertSame('frames/frame-1-classic-mono.png', $frame->overlay_path);
        $this->assertSame('both', $frame->photo_mode);
        $this->assertTrue($frame->is_active);
        $this->assertSame(1200, $frame->layout_json['canvas']['width']);
        $this->assertSame(1800, $frame->layout_json['canvas']['height']);
        $this->assertCount(8, $frame->layout_json['slots']);
        $this->assertSame(540, $frame->layout_json['slots'][0]['width']);
        $this->assertSame(380, $frame->layout_json['slots'][0]['height']);
        $this->assertSame(12, $frame->layout_json['slots'][0]['radius']);
        $this->assertSame(30, $frame->layout_json['slots'][0]['x']);
        $this->assertSame(30, $frame->layout_json['slots'][0]['y']);
        $this->assertSame(630, $frame->layout_json['slots'][1]['x']);
        $this->assertSame(440, $frame->layout_json['slots'][2]['y']);
        $this->assertSame(1640, $frame->layout_json['footer']['y']);
        $this->assertSame(160, $frame->layout_json['footer']['height']);

        $this->assertDatabaseHas('settings', ['key' => 'countdown_seconds', 'value' => '3']);
        $this->assertDatabaseHas('settings', ['key' => 'retention_days', 'value' => '7']);
        $this->assertDatabaseHas('settings', ['key' => 'business_name', 'value' => 'Nama Usaha']);
        $this->assertDatabaseHas('settings', ['key' => 'video_enabled', 'value' => '1']);
        $this->assertDatabaseHas('settings', ['key' => 'video_max_seconds', 'value' => '20']);
        $this->assertDatabaseHas('settings', ['key' => 'video_audio', 'value' => '0']);
        $this->assertDatabaseHas('settings', ['key' => 'require_voucher', 'value' => '0']);
        $this->assertDatabaseHas('settings', ['key' => 'operator_pin_hash', 'value' => null]);
        $this->assertDatabaseHas('settings', ['key' => 'public_base_url', 'value' => '']);
        $this->assertDatabaseHas('settings', ['key' => 'print_copies_default', 'value' => '1']);
        $this->assertDatabaseHas('settings', ['key' => 'print_two_up', 'value' => '0']);
        $this->assertDatabaseHas('settings', ['key' => 'review_before_print', 'value' => '0']);
    }

    public function test_admin_seeder_creates_admin_when_env_present(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        putenv('ADMIN_EMAIL=admin@example.com');
        putenv('ADMIN_PASSWORD=secret-password');
        $_ENV['ADMIN_EMAIL'] = 'admin@example.com';
        $_ENV['ADMIN_PASSWORD'] = 'secret-password';
        $_SERVER['ADMIN_EMAIL'] = 'admin@example.com';
        $_SERVER['ADMIN_PASSWORD'] = 'secret-password';

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin@example.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->is_admin);

        // Cleanup env to avoid leaking into other tests.
        putenv('ADMIN_EMAIL');
        putenv('ADMIN_PASSWORD');
        unset($_ENV['ADMIN_EMAIL'], $_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_EMAIL'], $_SERVER['ADMIN_PASSWORD']);
    }

    public function test_setting_get_and_put_use_database_and_cache(): void
    {
        Cache::flush();

        $this->assertSame('fallback', Setting::get('missing', 'fallback'));

        Setting::put('business_name', 'Studio Kita');
        $this->assertSame('Studio Kita', Setting::get('business_name'));

        // Value should be readable from cache-backed path.
        $this->assertSame('Studio Kita', Cache::get(Setting::cacheKey('business_name')));

        // Update should overwrite both DB and cache.
        Setting::put('business_name', 'Studio Baru');
        $this->assertDatabaseHas('settings', ['key' => 'business_name', 'value' => 'Studio Baru']);
        $this->assertSame('Studio Baru', Setting::get('business_name'));
    }

    public function test_booth_session_codes_are_unique_12_char_lowercase_alphanumeric(): void
    {
        $frame = Frame::factory()->create();

        $sessions = BoothSession::factory()->count(20)->create([
            'frame_id' => $frame->id,
        ]);

        $codes = $sessions->pluck('code');

        $this->assertCount(20, $codes->unique());
        $codes->each(function (string $code): void {
            $this->assertMatchesRegularExpression('/^[a-z0-9]{12}$/', $code);
        });
    }
}
