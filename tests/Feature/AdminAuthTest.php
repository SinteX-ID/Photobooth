<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function admin(array $overrides = []): User
    {
        return User::factory()->create(array_merge($overrides, ['is_admin' => true]));
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/frames')->assertRedirect(route('admin.login'));
        $this->get('/admin/gallery')->assertRedirect(route('admin.login'));
        $this->get('/admin/vouchers')->assertRedirect(route('admin.login'));
        $this->get('/admin/settings')->assertRedirect(route('admin.login'));
    }

    public function test_login_page_renders_with_a_csrf_token(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee('name="_token"', false);
        $response->assertSee('Masuk ke dashboard');
    }

    public function test_admin_can_login_and_open_the_dashboard(): void
    {
        $admin = $this->admin(['email' => 'admin@example.com']);

        $response = $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Penyimpanan sesi')
            ->assertSee('Keluar')
            ->assertSee(route('admin.logout'), false);
    }

    public function test_login_returns_to_the_intended_admin_page(): void
    {
        $this->admin(['email' => 'admin@example.com']);

        $this->get('/admin/frames')->assertRedirect(route('admin.login'));

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect('/admin/frames');
    }

    public function test_wrong_password_keeps_the_guest_out(): void
    {
        $this->admin(['email' => 'admin@example.com']);

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'not-the-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_non_admin_credentials_are_rejected_and_logged_out(): void
    {
        User::factory()->create([
            'email' => 'operator@example.com',
            'is_admin' => false,
        ]);

        $this->post('/admin/login', [
            'email' => 'operator@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_non_admin_users_receive_a_403(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        foreach (['/admin', '/admin/frames', '/admin/gallery', '/admin/vouchers', '/admin/settings'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_session_id_is_regenerated_on_login(): void
    {
        $this->admin(['email' => 'admin@example.com']);

        $cookieName = config('session.cookie');
        $oldId = Str::random(40);

        $response = $this->withCookie($cookieName, $oldId)->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));

        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === $cookieName);

        $this->assertNotNull($sessionCookie);
        $this->assertNotSame($oldId, $sessionCookie->getValue());
    }

    public function test_logout_clears_the_session_and_redirects_to_login(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/logout')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest();

        // Only POST is accepted for logout.
        $this->actingAs($admin)->get('/admin/logout')->assertStatus(405);
    }

    public function test_login_is_locked_out_after_five_failed_attempts(): void
    {
        $this->admin(['email' => 'admin@example.com']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // The correct password does not bypass an active lockout.
        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertStatus(429);

        $this->assertGuest();
    }
}
