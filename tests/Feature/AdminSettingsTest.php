<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Photobooth Ari',
            'countdown_seconds' => 3,
            'retention_days' => 7,
            'video_enabled' => '1',
            'video_max_seconds' => 15,
            'video_audio' => '0',
            'public_base_url' => 'https://photobooth.example.com',
            'print_copies_default' => 1,
            'print_two_up' => '0',
            'review_before_print' => '0',
            'require_voucher' => '0',
        ], $overrides);
    }

    public function test_guests_and_non_admins_cannot_reach_settings(): void
    {
        $this->get('/admin/settings')->assertRedirect(route('admin.login'));

        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
        $this->actingAs($user)->put('/admin/settings', $this->payload())->assertForbidden();
    }

    public function test_page_renders_current_values_and_never_the_pin_hash(): void
    {
        $admin = $this->admin();
        Setting::put('business_name', 'Studio Kilat');
        Setting::put('countdown_seconds', 5);
        Setting::put('operator_pin_hash', Hash::make('4321'));

        $response = $this->actingAs($admin)->get('/admin/settings');

        $response->assertOk();
        $response->assertSee('Studio Kilat');
        $response->assertSee('PIN sudah diatur');
        $response->assertDontSee(Hash::make('4321'));
        $response->assertDontSee('$2y$', false);
    }

    public function test_update_saves_every_value_and_clears_the_cache(): void
    {
        $admin = $this->admin();

        // Warm the cache so the assertion proves the key was forgotten.
        Setting::put('business_name', 'Lama');
        $this->assertSame('Lama', Setting::get('business_name'));

        $response = $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'business_name' => 'Baru Sekali',
            'countdown_seconds' => '4',
            'retention_days' => '14',
            'video_enabled' => '0',
            'video_max_seconds' => '10',
            'video_audio' => '1',
            'print_copies_default' => '2',
            'print_two_up' => '1',
            'review_before_print' => '1',
            'require_voucher' => '1',
        ]));

        $response->assertRedirect(route('admin.settings.index'));
        $response->assertSessionHas('status');

        // The write-through cache was dropped, so reads come from the database.
        $this->assertFalse(Cache::has(Setting::cacheKey('business_name')));

        $this->assertSame('Baru Sekali', Setting::get('business_name'));
        $this->assertSame('4', Setting::get('countdown_seconds'));
        $this->assertSame('14', Setting::get('retention_days'));
        $this->assertSame('0', Setting::get('video_enabled'));
        $this->assertSame('10', Setting::get('video_max_seconds'));
        $this->assertSame('1', Setting::get('video_audio'));
        $this->assertSame('2', Setting::get('print_copies_default'));
        $this->assertSame('1', Setting::get('print_two_up'));
        $this->assertSame('1', Setting::get('review_before_print'));
        $this->assertSame('1', Setting::get('require_voucher'));
    }

    public function test_operator_pin_is_stored_hashed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'operator_pin' => '1234',
            'operator_pin_confirmation' => '1234',
        ]))->assertSessionHasNoErrors();

        $hash = Setting::get('operator_pin_hash');

        $this->assertIsString($hash);
        $this->assertNotSame('1234', $hash);
        $this->assertTrue(Hash::check('1234', $hash));
    }

    public function test_blank_pin_keeps_the_old_hash_and_remove_clears_it(): void
    {
        $admin = $this->admin();
        $oldHash = Hash::make('9876');
        Setting::put('operator_pin_hash', $oldHash);

        $this->actingAs($admin)
            ->put('/admin/settings', $this->payload(['operator_pin' => '', 'operator_pin_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame($oldHash, Setting::get('operator_pin_hash'));

        $this->actingAs($admin)
            ->put('/admin/settings', $this->payload(['operator_pin_remove' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Setting::get('operator_pin_hash'));
    }

    public function test_pin_must_be_four_to_eight_digits_and_confirmed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->payload([
                'operator_pin' => '12ab',
                'operator_pin_confirmation' => '12ab',
            ]))
            ->assertSessionHasErrors('operator_pin');

        $this->actingAs($admin)
            ->put('/admin/settings', $this->payload([
                'operator_pin' => '1234',
                'operator_pin_confirmation' => '1235',
            ]))
            ->assertSessionHasErrors('operator_pin');
    }

    public function test_numeric_ranges_are_enforced(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/settings', $this->payload([
                'countdown_seconds' => 0,
                'retention_days' => 365,
                'video_max_seconds' => 60,
                'print_copies_default' => 9,
                'public_base_url' => 'bukan-url',
            ]))
            ->assertSessionHasErrors([
                'countdown_seconds',
                'retention_days',
                'video_max_seconds',
                'print_copies_default',
                'public_base_url',
            ]);
    }

    public function test_logo_upload_replaces_the_previous_file_and_can_be_removed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
        ]))->assertSessionHasNoErrors();

        $first = Setting::get('logo_path');

        $this->assertIsString($first);
        Storage::disk('public')->assertExists($first);

        $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'logo' => UploadedFile::fake()->image('logo-baru.png', 300, 100),
        ]))->assertSessionHasNoErrors();

        $second = Setting::get('logo_path');

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'logo_remove' => '1',
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Setting::get('logo_path'));
        Storage::disk('public')->assertMissing($second);
    }

    public function test_logo_url_is_exposed_to_the_booth_api(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/settings', $this->payload([
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
        ]))->assertSessionHasNoErrors();

        $logoPath = Setting::get('logo_path');

        $response = $this->getJson('/api/v1/settings');

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $response->assertJsonPath('data.logo_url', url($logoPath));
    }
}
