<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_dashboard_summarises_voucher_usage_per_day(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        Voucher::factory()->count(3)->used()->create(['used_at' => now()]);
        Voucher::factory()->used()->create(['used_at' => now()->subDay()]);
        Voucher::factory()->count(2)->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Voucher terpakai per hari');
        $response->assertViewHas('vouchersToday', 3);
        $response->assertViewHas('vouchersAvailable', 2);

        $series = $response->viewData('voucherUsage');

        $this->assertCount(7, $series);
        $this->assertSame(today()->toDateString(), $series[6]['date']);
        $this->assertSame(3, $series[6]['total']);
        $this->assertSame(1, $series[5]['total']);
        $this->assertSame(0, $series[0]['total']);
    }
}
