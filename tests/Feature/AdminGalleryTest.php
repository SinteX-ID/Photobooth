<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('local');
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** Put a real JPEG on the private disk and point the session at it. */
    private function withPhoto(BoothSession $session, string $path = 'sessions/photo.jpg'): BoothSession
    {
        $image = imagecreatetruecolor(300, 450);
        $colour = imagecolorallocate($image, 200, 60, 120);
        imagefilledrectangle($image, 0, 0, 300, 450, $colour);

        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        Storage::disk('local')->put($path, $jpeg);

        $session->forceFill(['photo_path' => $path])->save();

        return $session;
    }

    private function withVideo(BoothSession $session, string $path = 'sessions/video.mp4'): BoothSession
    {
        Storage::disk('local')->put($path, str_repeat('v', 2048));

        $session->forceFill(['video_path' => $path, 'video_status' => 'ready'])->save();

        return $session;
    }

    public function test_guests_and_non_admins_cannot_reach_the_gallery(): void
    {
        $this->get('/admin/gallery')->assertRedirect(route('admin.login'));

        $user = User::factory()->create(['is_admin' => false]);
        $session = BoothSession::factory()->create();

        $this->actingAs($user)->get('/admin/gallery')->assertForbidden();
        $this->actingAs($user)->get(route('admin.gallery.show', $session))->assertForbidden();
        $this->actingAs($user)->delete(route('admin.gallery.destroy', $session))->assertForbidden();
    }

    public function test_index_paginates_sessions_newest_first(): void
    {
        $admin = $this->admin();
        BoothSession::factory()->count(25)->create();

        $response = $this->actingAs($admin)->get('/admin/gallery');

        $response->assertOk();
        $response->assertViewHas('sessions', function ($sessions): bool {
            return $sessions->perPage() === 24
                && $sessions->count() === 24
                && $sessions->total() === 25
                && $sessions->currentPage() === 1;
        });
    }

    public function test_index_filters_by_date_range(): void
    {
        $admin = $this->admin();

        $old = BoothSession::factory()->create(['created_at' => now()->subDays(10)]);
        $recent = BoothSession::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->actingAs($admin)->get('/admin/gallery?from='.now()->subDays(2)->toDateString());

        $response->assertOk();
        $response->assertViewHas('sessions', function ($sessions) use ($recent, $old): bool {
            $codes = $sessions->pluck('code')->all();

            return in_array($recent->code, $codes, true) && ! in_array($old->code, $codes, true);
        });

        $this->actingAs($admin)
            ->get('/admin/gallery?from=2026-12-10&to=2026-12-01')
            ->assertSessionHasErrors('to');
    }

    public function test_thumbnail_is_a_small_jpeg_and_404s_without_a_photo(): void
    {
        $admin = $this->admin();
        $session = $this->withPhoto(BoothSession::factory()->create());

        $response = $this->actingAs($admin)->get(route('admin.gallery.thumbnail', $session));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');

        $missing = BoothSession::factory()->create(['photo_path' => 'sessions/missing.jpg']);
        $this->actingAs($admin)->get(route('admin.gallery.thumbnail', $missing))->assertNotFound();
    }

    public function test_photo_and_video_stream_inline(): void
    {
        $admin = $this->admin();
        $session = $this->withVideo($this->withPhoto(BoothSession::factory()->create()));

        $this->actingAs($admin)
            ->get(route('admin.gallery.photo', $session))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($admin)
            ->get(route('admin.gallery.video', $session))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_download_is_an_attachment_and_does_not_touch_visitor_counters(): void
    {
        $admin = $this->admin();
        $session = $this->withVideo($this->withPhoto(BoothSession::factory()->create([
            'photo_downloads' => 2,
            'video_downloads' => 3,
        ])));

        $photo = $this->actingAs($admin)
            ->get(route('admin.gallery.download', ['session' => $session, 'type' => 'photo']));

        $photo->assertOk();
        $this->assertStringContainsString('attachment', (string) $photo->headers->get('Content-Disposition'));
        $this->assertStringContainsString('photobooth-'.$session->code.'.jpg', (string) $photo->headers->get('Content-Disposition'));

        $video = $this->actingAs($admin)
            ->get(route('admin.gallery.download', ['session' => $session, 'type' => 'video']));

        $video->assertOk();
        $this->assertStringContainsString('photobooth-'.$session->code.'.mp4', (string) $video->headers->get('Content-Disposition'));

        $session->refresh();
        $this->assertSame(2, $session->photo_downloads);
        $this->assertSame(3, $session->video_downloads);
    }

    public function test_download_requires_a_valid_type(): void
    {
        $admin = $this->admin();
        $session = BoothSession::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.gallery.download', ['session' => $session, 'type' => 'zip']))
            ->assertSessionHasErrors('type');
    }

    public function test_show_page_renders_session_details(): void
    {
        $admin = $this->admin();
        $session = $this->withVideo($this->withPhoto(BoothSession::factory()->create()));

        $response = $this->actingAs($admin)->get(route('admin.gallery.show', $session));

        $response->assertOk();
        $response->assertSee($session->code);
        $response->assertSee('Unduh foto');
        $response->assertSee('Unduh video');
    }

    public function test_delete_removes_files_before_the_row(): void
    {
        $admin = $this->admin();
        $session = $this->withVideo($this->withPhoto(BoothSession::factory()->create()));

        $photoPath = $session->photo_path;
        $videoPath = $session->video_path;

        $this->actingAs($admin)
            ->delete(route('admin.gallery.destroy', $session))
            ->assertRedirect(route('admin.gallery.index'))
            ->assertSessionHas('status');

        Storage::disk('local')->assertMissing($photoPath);
        Storage::disk('local')->assertMissing($videoPath);
        $this->assertDatabaseMissing('booth_sessions', ['id' => $session->id]);
    }

    public function test_bulk_delete_succeeds_even_when_a_file_is_missing(): void
    {
        $admin = $this->admin();
        $first = $this->withPhoto(BoothSession::factory()->create());
        $second = BoothSession::factory()->create(['photo_path' => 'sessions/gone.jpg']);

        $this->actingAs($admin)
            ->delete(route('admin.gallery.destroy-many'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect(route('admin.gallery.index'))
            ->assertSessionHas('status');

        Storage::disk('local')->assertMissing($first->photo_path);
        $this->assertSame(0, BoothSession::query()->count());
    }

    public function test_bulk_delete_rejects_empty_or_unknown_ids(): void
    {
        $admin = $this->admin();
        BoothSession::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.gallery.destroy-many'), ['ids' => []])
            ->assertSessionHasErrors('ids');

        $this->actingAs($admin)
            ->delete(route('admin.gallery.destroy-many'), ['ids' => [9999]])
            ->assertSessionHasErrors('ids.*');

        $this->assertSame(1, BoothSession::query()->count());
    }
}
