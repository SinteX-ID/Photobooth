<?php

namespace Tests\Feature;

use App\Jobs\NormalizeVideo;
use App\Models\BoothSession;
use App\Models\Frame;
use App\Models\Setting;
use App\Support\CommandRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\FakeCommandRunner;
use Tests\TestCase;

class NormalizeVideoJobTest extends TestCase
{
    use RefreshDatabase;

    private FakeCommandRunner $runner;

    private BoothSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Setting::put('video_max_seconds', 20);
        Setting::put('video_audio', 0);

        $frame = Frame::factory()->create();

        Storage::disk('local')->put('sessions/2026/12/original.webm', 'original-video-bytes');

        $this->session = BoothSession::factory()->create([
            'frame_id' => $frame->id,
            'photo_path' => 'sessions/2026/12/photo.jpg',
            'video_path' => 'sessions/2026/12/original.webm',
            'video_status' => 'pending',
            'expires_at' => now()->addDays(7),
        ]);

        $this->runner = new FakeCommandRunner;
        $this->app->instance(CommandRunner::class, $this->runner);
    }

    public function test_it_normalizes_video_and_replaces_the_original(): void
    {
        (new NormalizeVideo($this->session))->handle($this->runner);

        $ffmpeg = $this->runner->commandContaining('ffmpeg');
        $this->assertNotNull($ffmpeg);

        // Safe execution: argument array through nice, never a shell string.
        $this->assertSame('nice', $ffmpeg[0]);
        $this->assertContains('-nostdin', $ffmpeg);
        $this->assertContains('libx264', $ffmpeg);
        $this->assertContains('yuv420p', $ffmpeg);
        $this->assertContains('+faststart', $ffmpeg);
        $this->assertContains('28', $ffmpeg);
        $this->assertContains('-t', $ffmpeg);
        $this->assertSame('20', $ffmpeg[array_search('-t', $ffmpeg, true) + 1]);
        $this->assertContains('-an', $ffmpeg);

        $probe = $this->runner->commandContaining('ffprobe');
        $this->assertNotNull($probe);

        foreach ($this->runner->calls as $call) {
            $this->assertSame(120, $call['timeout']);
        }

        $this->session->refresh();
        $this->assertSame('ready', $this->session->video_status);
        $this->assertMatchesRegularExpression(
            '#^sessions/2026/12/[0-9a-f-]{36}\.mp4$#',
            $this->session->video_path,
        );
        Storage::disk('local')->assertExists($this->session->video_path);
        Storage::disk('local')->assertMissing('sessions/2026/12/original.webm');

        // No leftover .part.mp4 file.
        $files = Storage::disk('local')->allFiles('sessions/2026/12');
        $this->assertSame([], array_filter($files, fn (string $path): bool => str_contains($path, '.part.')));
    }

    public function test_it_keeps_audio_tracks_when_enabled(): void
    {
        Setting::put('video_audio', 1);

        (new NormalizeVideo($this->session))->handle($this->runner);

        $ffmpeg = $this->runner->commandContaining('ffmpeg');
        $this->assertNotNull($ffmpeg);

        $this->assertContains('aac', $ffmpeg);
        $this->assertContains('0:a:0?', $ffmpeg);
        $this->assertNotContains('-an', $ffmpeg);
    }

    public function test_ffmpeg_failure_throws_and_keeps_the_original(): void
    {
        $this->runner->ffmpegExitCode = 1;

        try {
            (new NormalizeVideo($this->session))->handle($this->runner);
            $this->fail('Expected the job to throw on ffmpeg failure.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ffmpeg gagal', $exception->getMessage());
        }

        $this->session->refresh();
        $this->assertSame('pending', $this->session->video_status);
        $this->assertSame('sessions/2026/12/original.webm', $this->session->video_path);
        Storage::disk('local')->assertExists('sessions/2026/12/original.webm');

        $files = Storage::disk('local')->allFiles('sessions/2026/12');
        $this->assertSame([], array_filter($files, fn (string $path): bool => str_contains($path, '.part.')));
    }

    public function test_wrong_codec_from_ffprobe_fails_verification(): void
    {
        $this->runner->probeJson = '{"streams":[{"codec_name":"vp9"}],"format":{"duration":"10"}}';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('H.264');

        (new NormalizeVideo($this->session))->handle($this->runner);
    }

    public function test_video_longer_than_limit_fails_verification(): void
    {
        $this->runner->probeJson = '{"streams":[{"codec_name":"h264"}],"format":{"duration":"26"}}';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('melebihi batas');

        (new NormalizeVideo($this->session))->handle($this->runner);
    }

    public function test_failed_handler_marks_the_session_failed_and_keeps_the_original(): void
    {
        (new NormalizeVideo($this->session))->failed(new RuntimeException('boom'));

        $this->session->refresh();
        $this->assertSame('failed', $this->session->video_status);
        $this->assertSame('sessions/2026/12/original.webm', $this->session->video_path);
        Storage::disk('local')->assertExists('sessions/2026/12/original.webm');
    }

    public function test_session_without_video_is_a_no_op(): void
    {
        $this->session->forceFill(['video_path' => null, 'video_status' => 'none'])->save();

        (new NormalizeVideo($this->session->fresh()))->handle($this->runner);

        $this->assertSame([], $this->runner->calls);
        $this->assertSame('none', $this->session->fresh()->video_status);
    }

    public function test_job_retries_twice_and_times_out_below_the_worker_limit(): void
    {
        $job = new NormalizeVideo($this->session);

        $this->assertSame(3, $job->tries);
        $this->assertSame(160, $job->timeout);
    }
}
