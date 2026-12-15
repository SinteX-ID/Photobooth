<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DownloadPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The container forces the file cache store, which survives the app
        // instance; clear settings and rate-limit counters between tests.
        Cache::flush();

        Storage::fake('local');
        Setting::put('business_name', 'Studio Uji');
        Setting::put('public_base_url', '');

        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeSession(array $overrides = []): BoothSession
    {
        $session = BoothSession::factory()->create($overrides);

        Storage::disk('local')->put($session->photo_path, 'fake-jpeg-bytes');

        if ($session->video_path !== null) {
            Storage::disk('local')->put($session->video_path, 'fake-mp4-bytes');
        }

        return $session;
    }

    public function test_download_page_renders_for_valid_code_in_any_case(): void
    {
        $session = $this->makeSession();

        $this->get('/d/'.strtoupper($session->code))
            ->assertOk()
            ->assertSee('Foto kamu siap')
            ->assertSee('Unduh Foto')
            ->assertSee('Berlaku sampai')
            ->assertSee('Studio Uji');
    }

    public function test_download_page_hides_video_card_when_session_has_no_video(): void
    {
        $session = $this->makeSession();

        $this->get('/d/'.$session->code)
            ->assertOk()
            ->assertDontSee('Video sesi')
            ->assertDontSee('Unduh Video');
    }

    public function test_legacy_pending_video_is_served_because_no_conversion_runs(): void
    {
        // Older rows may still store "pending"; the host never converts videos,
        // so a stored file is immediately downloadable.
        $session = $this->makeSession([
            'video_path' => 'sessions/2026/12/video.mp4',
            'video_status' => 'pending',
        ]);

        $this->get('/d/'.$session->code)
            ->assertOk()
            ->assertSee('Video sesi')
            ->assertSee('Unduh Video');
    }

    public function test_download_page_shows_ready_video_download(): void
    {
        $session = $this->makeSession([
            'video_path' => 'sessions/2026/12/video.mp4',
            'video_status' => 'ready',
        ]);

        $this->get('/d/'.$session->code)
            ->assertOk()
            ->assertSee('Unduh Video')
            ->assertSee(route('download.video', ['code' => $session->code]), false);
    }

    public function test_photo_download_streams_attachment_and_increments_counter(): void
    {
        $session = $this->makeSession();

        $response = $this->get(route('download.photo', ['code' => $session->code]));

        $response->assertOk();
        $response->assertDownload('photobooth-'.$session->code.'.jpg');
        $response->assertHeader('content-type', 'image/jpeg');
        $this->assertSame('fake-jpeg-bytes', $response->streamedContent());
        $this->assertSame(1, $session->fresh()->photo_downloads);
    }

    public function test_photo_preview_is_inline_and_does_not_increment_counter(): void
    {
        $session = $this->makeSession();

        $response = $this->get(route('download.photo.preview', ['code' => $session->code]));

        $response->assertOk();
        $response->assertHeader('content-type', 'image/jpeg');

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringStartsNotWith('attachment', $disposition);
        $this->assertSame(0, $session->fresh()->photo_downloads);
    }

    public function test_video_download_streams_ready_video_and_increments_counter(): void
    {
        $session = $this->makeSession([
            'video_path' => 'sessions/2026/12/video.mp4',
            'video_status' => 'ready',
        ]);

        $response = $this->get(route('download.video', ['code' => $session->code]));

        $response->assertOk();
        $response->assertDownload('photobooth-'.$session->code.'.mp4');
        $response->assertHeader('content-type', 'video/mp4');
        $this->assertSame('fake-mp4-bytes', $response->streamedContent());
        $this->assertSame(1, $session->fresh()->video_downloads);
    }

    public function test_legacy_pending_video_downloads_instead_of_waiting(): void
    {
        $session = $this->makeSession([
            'video_path' => 'sessions/2026/12/video.mp4',
            'video_status' => 'pending',
        ]);

        $response = $this->get(route('download.video', ['code' => $session->code]));

        $response->assertOk();
        $response->assertDownload('photobooth-'.$session->code.'.mp4');
        $this->assertSame(1, $session->fresh()->video_downloads);
    }

    public function test_expired_code_returns_410_page(): void
    {
        $session = $this->makeSession(['expires_at' => now()->subMinute()]);

        $this->get('/d/'.$session->code)
            ->assertStatus(410)
            ->assertSee('kedaluwarsa');

        $this->get(route('download.photo', ['code' => $session->code]))
            ->assertStatus(410);
    }

    public function test_invalid_code_returns_404_and_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->get('/d/tidakada'.$attempt)
                ->assertStatus(404)
                ->assertSee('tidak ditemukan');
        }

        $this->get('/d/tidakada31')
            ->assertStatus(429)
            ->assertSee('Terlalu banyak percobaan')
            ->assertHeader('Retry-After');
    }

    public function test_valid_page_views_never_count_against_invalid_code_limit(): void
    {
        $session = $this->makeSession();

        for ($attempt = 0; $attempt < 35; $attempt++) {
            $this->get('/d/'.$session->code)->assertOk();
        }
    }

    public function test_missing_photo_file_returns_friendly_page(): void
    {
        $session = $this->makeSession();
        Storage::disk('local')->delete($session->photo_path);

        $this->get('/d/'.$session->code)
            ->assertStatus(404)
            ->assertSee('Foto tidak ditemukan');
    }
}
