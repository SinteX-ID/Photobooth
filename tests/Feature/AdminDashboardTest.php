<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('local');
        $this->withoutVite();
    }

    public function test_dashboard_shows_session_and_activity_totals(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        // 3 sessions today and 2 older ones.
        BoothSession::factory()->count(3)->create([
            'created_at' => now(),
            'print_count' => 2,
            'photo_downloads' => 1,
            'video_downloads' => 1,
        ]);
        BoothSession::factory()->count(2)->create([
            'created_at' => now()->subDays(3),
            'print_count' => 5,
            'photo_downloads' => 2,
            'video_downloads' => 1,
        ]);

        Voucher::factory()->count(2)->used()->create();
        Voucher::factory()->create(['used_at' => now()->subDay()]);

        Storage::disk('local')->put('sessions/2026/12/a.jpg', str_repeat('a', 1024 * 1024));
        Storage::disk('local')->put('sessions/2026/12/b.jpg', str_repeat('b', 1024 * 1024 * 2));

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();

        // 2 prints x 3 sessions + 5 prints x 2 sessions.
        $response->assertSee('data-stat="sessions-today">3<', false);
        $response->assertSee('data-stat="sessions-total">5<', false);
        $response->assertSee('data-stat="total-prints">16<', false);

        // (1 photo + 1 video) x 3 + (2 photos + 1 video) x 2.
        $response->assertSee('data-stat="total-downloads">12<', false);
        $response->assertSee('data-stat="vouchers-today">2<', false);
        $response->assertSee('data-stat="disk-used">3 MB<', false);
    }

    public function test_dashboard_renders_with_empty_data(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSee('data-stat="sessions-today">0<', false);
        $response->assertSee('data-stat="sessions-total">0<', false);
        $response->assertSee('data-stat="total-prints">0<', false);
        $response->assertSee('data-stat="total-downloads">0<', false);
        $response->assertSee('data-stat="vouchers-today">0<', false);
        $response->assertSee('data-stat="disk-used">0 B<', false);
    }
}
