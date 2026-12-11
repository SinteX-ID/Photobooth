<?php

namespace Tests\Feature;

use App\Jobs\NormalizeVideo;
use App\Models\BoothSession;
use App\Models\Frame;
use App\Models\Setting;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BoothSessionUploadTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/booth-sessions';

    private Frame $frame;

    protected function setUp(): void
    {
        parent::setUp();

        // The container env forces the file cache store, which outlives the
        // per-test application instance; clear it so settings/rate limits and
        // voucher usage never leak between tests.
        Cache::flush();

        Storage::fake('local');
        Queue::fake();

        Setting::put('require_voucher', 0);

        $this->frame = Frame::factory()->create();
    }

    private function photo(int $width = 300, int $height = 450): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', $width, $height);
    }

    private function mp4(): UploadedFile
    {
        $header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

        // `mimeType()` mirrors what Symfony reports for a real uploaded MP4;
        // the finfo check still inspects the actual bytes.
        return UploadedFile::fake()->createWithContent('take.mp4', $header)->mimeType('video/mp4');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'photo' => $this->photo(),
            'photo_mode' => 4,
            'frame_id' => $this->frame->id,
            'device_id' => 'web-kiosk-1',
        ], $overrides);
    }

    public function test_valid_upload_stores_reencoded_jpeg_on_private_disk(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload());

        $response->assertCreated();
        $response->assertJsonPath('ok', true);

        $code = $response->json('data.code');
        $this->assertIsString($code);
        $this->assertSame(12, strlen($code));

        $session = BoothSession::query()->firstOrFail();
        $this->assertSame($code, $session->code);
        $this->assertSame(4, $session->photo_mode);
        $this->assertSame($this->frame->id, $session->frame_id);
        $this->assertSame('web-kiosk-1', $session->device_id);
        $this->assertSame('none', $session->video_status);
        $this->assertNull($session->video_path);

        $this->assertMatchesRegularExpression(
            '#^sessions/\d{4}/\d{2}/[0-9a-f-]{36}\.jpg$#',
            $session->photo_path,
        );
        Storage::disk('local')->assertExists($session->photo_path);

        $stored = Storage::disk('local')->get($session->photo_path);
        $this->assertIsString($stored);

        $info = getimagesizefromstring($stored);
        $this->assertNotFalse($info);
        $this->assertSame(300, $info[0]);
        $this->assertSame(450, $info[1]);
        $this->assertSame('image/jpeg', $info['mime']);

        // expires_at = now + retention_days (default 7)
        $this->assertTrue($session->expires_at->between(now()->addDays(6), now()->addDays(8)));

        $this->assertStringEndsWith('/d/'.$code, (string) $response->json('data.download_url'));
        $this->assertSame('none', $response->json('data.video_status'));
        $this->assertNotNull($response->json('data.expires_at'));

        Queue::assertNotPushed(NormalizeVideo::class);
    }

    public function test_video_upload_sets_pending_and_dispatches_normalization(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload(['video' => $this->mp4()]));

        $response->assertCreated();
        $response->assertJsonPath('data.video_status', 'pending');

        $session = BoothSession::query()->firstOrFail();
        $this->assertSame('pending', $session->video_status);
        $this->assertMatchesRegularExpression(
            '#^sessions/\d{4}/\d{2}/[0-9a-f-]{36}\.(mp4|webm|mov)$#',
            $session->video_path,
        );
        Storage::disk('local')->assertExists($session->video_path);

        Queue::assertPushed(NormalizeVideo::class, function (NormalizeVideo $job) use ($session): bool {
            return $job->session->is($session);
        });
    }

    public function test_non_image_file_is_rejected(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload([
            'photo' => UploadedFile::fake()->createWithContent('photo.jpg', 'this is not an image'),
        ]));

        $response->assertStatus(422);
        $response->assertJsonPath('ok', false);
        $response->assertJsonPath('error.code', 'validation_error');
        $this->assertArrayHasKey('photo', $response->json('error.fields'));

        $this->assertDatabaseCount('booth_sessions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('sessions'));
    }

    public function test_spoofed_mime_type_is_rejected_by_real_mime_check(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload([
            'photo' => UploadedFile::fake()
                ->createWithContent('photo.jpg', 'still not an image')
                ->mimeType('image/jpeg'),
        ]));

        $response->assertStatus(422);
        $this->assertArrayHasKey('photo', $response->json('error.fields'));
        $this->assertDatabaseCount('booth_sessions', 0);
    }

    public function test_oversized_photo_is_rejected(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload([
            'photo' => $this->photo()->size(8193),
        ]));

        $response->assertStatus(422);
        $this->assertArrayHasKey('photo', $response->json('error.fields'));
        $this->assertDatabaseCount('booth_sessions', 0);
    }

    public function test_oversized_video_is_rejected(): void
    {
        $response = $this->post(self::ENDPOINT, $this->payload([
            'video' => $this->mp4()->size(40961),
        ]));

        $response->assertStatus(422);
        $this->assertArrayHasKey('video', $response->json('error.fields'));
        $this->assertDatabaseCount('booth_sessions', 0);
    }

    public function test_invalid_photo_mode_and_frame_are_rejected(): void
    {
        $this->post(self::ENDPOINT, $this->payload(['photo_mode' => 5]))
            ->assertStatus(422);

        $this->post(self::ENDPOINT, $this->payload(['frame_id' => 999999]))
            ->assertStatus(422);

        $this->assertDatabaseCount('booth_sessions', 0);
    }

    public function test_voucher_is_required_when_setting_is_enabled(): void
    {
        Setting::put('require_voucher', 1);

        $response = $this->post(self::ENDPOINT, $this->payload());

        $response->assertStatus(422);
        $this->assertArrayHasKey('voucher_code', $response->json('error.fields'));
        $this->assertDatabaseCount('booth_sessions', 0);
    }

    public function test_voucher_can_only_be_used_once(): void
    {
        Setting::put('require_voucher', 1);
        $voucher = Voucher::factory()->create(['code' => 'HEMAT123']);

        $first = $this->post(self::ENDPOINT, $this->payload(['voucher_code' => 'hemat123']));
        $first->assertCreated();

        $voucher->refresh();
        $this->assertNotNull($voucher->used_at);
        $this->assertDatabaseCount('booth_sessions', 1);

        $storedAfterFirst = Storage::disk('local')->allFiles('sessions');

        $second = $this->post(self::ENDPOINT, $this->payload(['voucher_code' => 'HEMAT123']));

        $second->assertStatus(422);
        $this->assertArrayHasKey('voucher_code', $second->json('error.fields'));
        $this->assertDatabaseCount('booth_sessions', 1);

        // The rejected attempt must clean up the photo it wrote before the transaction.
        $this->assertSame($storedAfterFirst, Storage::disk('local')->allFiles('sessions'));
    }

    public function test_unknown_voucher_code_is_rejected(): void
    {
        Setting::put('require_voucher', 1);

        $response = $this->post(self::ENDPOINT, $this->payload(['voucher_code' => 'TIDAKADA']));

        $response->assertStatus(422);
        $this->assertArrayHasKey('voucher_code', $response->json('error.fields'));
        $this->assertSame([], Storage::disk('local')->allFiles('sessions'));
    }

    public function test_upload_is_rate_limited_to_sixty_per_hour_per_ip(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->post(self::ENDPOINT, $this->payload([
                'photo' => $this->photo(10, 10),
                'device_id' => 'kiosk-'.$i,
            ]))->assertCreated();
        }

        $response = $this->post(self::ENDPOINT, $this->payload([
            'photo' => $this->photo(10, 10),
        ]));

        $response->assertStatus(429);
        $response->assertJsonPath('error.code', 'too_many_requests');
        $this->assertDatabaseCount('booth_sessions', 60);
    }
}
