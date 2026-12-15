<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CronCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_prune_expired_removes_rows_and_files_only_for_expired_sessions(): void
    {
        $expired = BoothSession::factory()->create(['expires_at' => now()->subDay()]);
        $live = BoothSession::factory()->create(['expires_at' => now()->addDay()]);

        Storage::disk('local')->put($expired->photo_path, 'old-photo');
        Storage::disk('local')->put($live->photo_path, 'new-photo');

        $this->artisan('booth:prune-expired')->assertSuccessful();

        $this->assertDatabaseMissing('booth_sessions', ['id' => $expired->id]);
        $this->assertDatabaseHas('booth_sessions', ['id' => $live->id]);
        Storage::disk('local')->assertMissing($expired->photo_path);
        Storage::disk('local')->assertExists($live->photo_path);
    }

    public function test_prune_expired_dry_run_changes_nothing(): void
    {
        $expired = BoothSession::factory()->create(['expires_at' => now()->subDay()]);
        Storage::disk('local')->put($expired->photo_path, 'old-photo');

        $this->artisan('booth:prune-expired', ['--dry-run' => true])->assertSuccessful();

        $this->assertDatabaseHas('booth_sessions', ['id' => $expired->id]);
        Storage::disk('local')->assertExists($expired->photo_path);
    }

    public function test_cron_check_fails_without_a_heartbeat(): void
    {
        Setting::put('scheduler_last_run_at', null);

        $this->artisan('booth:cron-check')->assertFailed();
    }

    public function test_cron_check_succeeds_with_a_fresh_heartbeat(): void
    {
        Setting::put('scheduler_last_run_at', now()->subSeconds(10)->toIso8601String());

        $this->artisan('booth:cron-check')->assertSuccessful();
    }

    public function test_cron_check_json_reports_the_queue_and_heartbeat(): void
    {
        Setting::put('scheduler_last_run_at', now()->toIso8601String());

        $this->artisan('booth:cron-check', ['--json' => true])
            ->expectsOutputToContain('"healthy": true')
            ->assertSuccessful();
    }
}
