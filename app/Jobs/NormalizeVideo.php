<?php

namespace App\Jobs;

use App\Models\BoothSession;
use App\Models\Setting;
use App\Support\CommandRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Converts an uploaded video to MP4/H.264 so iPhone and Android can play it.
 *
 * Runs in the worker container (ffmpeg + ffprobe are in the runtime image).
 * Every command is an argument array; nothing is ever passed through a shell.
 */
class NormalizeVideo implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Initial attempt + 2 retries. */
    public int $tries = 3;

    /** Must stay below the worker --timeout (180s) and above the 120s process timeout. */
    public int $timeout = 160;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public BoothSession $session) {}

    public function handle(CommandRunner $runner): void
    {
        $session = $this->session->fresh();

        if ($session === null || $session->video_path === null || $session->video_status !== 'pending') {
            return;
        }

        $disk = Storage::disk('local');
        $originalPath = $session->video_path;
        $sourcePath = $disk->path($originalPath);

        if (! is_file($sourcePath)) {
            throw new RuntimeException("File video sumber tidak ditemukan: {$originalPath}");
        }

        $directory = dirname($originalPath);
        $baseName = Str::uuid()->toString();
        $partRelative = "{$directory}/{$baseName}.part.mp4";
        $readyRelative = "{$directory}/{$baseName}.mp4";
        $partPath = $disk->path($partRelative);
        $readyPath = $disk->path($readyRelative);

        $maxSeconds = max(1, (int) Setting::get('video_max_seconds', 20));
        $withAudio = (int) Setting::get('video_audio', 0) === 1;

        try {
            $this->convert($runner, $sourcePath, $partPath, $maxSeconds, $withAudio);
            $this->verify($runner, $partPath, $maxSeconds);

            if (! @rename($partPath, $readyPath)) {
                throw new RuntimeException('Gagal memindahkan video hasil normalisasi.');
            }

            DB::transaction(function () use ($session, $readyRelative): void {
                $session->forceFill([
                    'video_path' => $readyRelative,
                    'video_status' => 'ready',
                ])->save();
            });

            try {
                $disk->delete($originalPath);
            } catch (Throwable $exception) {
                // The DB already points at the new file; an orphan must not retry the job.
                Log::warning('[NormalizeVideo] Gagal menghapus video asli', [
                    'session_id' => $session->id,
                    'path' => $originalPath,
                    'error' => $exception->getMessage(),
                ]);
            }
        } catch (Throwable $exception) {
            if (is_file($partPath)) {
                @unlink($partPath);
            }

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $session = $this->session->fresh();

        if ($session === null || $session->video_status === 'ready') {
            return;
        }

        $session->forceFill(['video_status' => 'failed'])->save();

        Log::warning('[NormalizeVideo] Normalisasi gagal, video asli dipertahankan', [
            'session_id' => $session->id,
            'path' => $session->video_path,
            'error' => $exception?->getMessage(),
        ]);
    }

    private function convert(CommandRunner $runner, string $source, string $output, int $maxSeconds, bool $withAudio): void
    {
        $command = [
            'nice', '-n', '10',
            'ffmpeg',
            '-y',
            '-nostdin',
            '-hide_banner',
            '-loglevel', 'error',
            '-i', $source,
            '-t', (string) $maxSeconds,
            '-vf', "scale=-2:'min(720,ih)'",
            '-c:v', 'libx264',
            '-preset', 'medium',
            '-crf', '28',
            '-pix_fmt', 'yuv420p',
            '-movflags', '+faststart',
            '-map', '0:v:0',
        ];

        if ($withAudio) {
            $command = array_merge($command, ['-map', '0:a:0?', '-c:a', 'aac', '-b:a', '128k']);
        } else {
            $command[] = '-an';
        }

        $command[] = $output;

        $result = $runner->run($command, 120);

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException('ffmpeg gagal: '.trim($result['error_output']));
        }
    }

    private function verify(CommandRunner $runner, string $path, int $maxSeconds): void
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw new RuntimeException('Hasil normalisasi kosong.');
        }

        $command = [
            'nice', '-n', '10',
            'ffprobe',
            '-v', 'error',
            '-select_streams', 'v:0',
            '-show_entries', 'stream=codec_name:format=duration',
            '-of', 'json',
            $path,
        ];

        $result = $runner->run($command, 120);

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException('ffprobe gagal: '.trim($result['error_output']));
        }

        $data = json_decode($result['output'], true);

        if (! is_array($data)) {
            throw new RuntimeException('Output ffprobe tidak valid.');
        }

        $codec = $data['streams'][0]['codec_name'] ?? null;
        $duration = (float) ($data['format']['duration'] ?? 0);

        if ($codec !== 'h264') {
            throw new RuntimeException("Codec video hasil normalisasi bukan H.264 ({$codec}).");
        }

        if ($duration <= 0) {
            throw new RuntimeException('Durasi video hasil normalisasi tidak valid.');
        }

        if ($duration > $maxSeconds + 1.5) {
            throw new RuntimeException("Durasi video melebihi batas {$maxSeconds} detik.");
        }
    }
}
