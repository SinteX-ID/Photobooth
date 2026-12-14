<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SettingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_settings_endpoint_exposes_public_download_settings(): void
    {
        Setting::put('public_base_url', 'https://booth.example.com');
        Setting::put('retention_days', 10);
        Setting::put('print_copies_default', 3);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.public_base_url', 'https://booth.example.com')
            ->assertJsonPath('data.retention_days', 10)
            ->assertJsonPath('data.print_copies_default', 3)
            ->assertJsonPath('data.print_two_up', false)
            ->assertJsonPath('data.review_before_print', false);
    }

    public function test_settings_endpoint_exposes_print_options(): void
    {
        Setting::put('print_two_up', 1);
        Setting::put('review_before_print', 1);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.print_two_up', true)
            ->assertJsonPath('data.review_before_print', true);
    }

    public function test_settings_endpoint_clamps_print_copies_and_retention_days(): void
    {
        Setting::put('retention_days', 0);
        Setting::put('print_copies_default', 9);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.retention_days', 1)
            ->assertJsonPath('data.print_copies_default', 4);
    }
}
