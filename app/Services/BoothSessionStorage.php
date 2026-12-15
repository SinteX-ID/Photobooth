<?php

namespace App\Services;

use App\Models\BoothSession;
use App\Models\Setting;
use App\Models\Voucher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Persists one booth session: GD re-encode of the photo, private-disk storage
 * for photo/video, and atomic voucher consumption.
 *
 * Videos are stored as uploaded by the browser (MP4); this host cannot convert
 * them server-side, so video_status is always "ready" when a file exists.
 */
class BoothSessionStorage
{
    /** JPEG quality for the stored photo (0-100). */
    private const JPEG_QUALITY = 85;

    /**
     * @param  array{photo_mode: int|string, frame_id: int|string, device_id?: string|null, voucher_code?: string|null}  $data
     */
    public function store(UploadedFile $photo, ?UploadedFile $video, array $data): BoothSession
    {
        $directory = 'sessions/'.now()->format('Y/m');

        $photoPath = $this->storePhoto($photo, $directory);
        $videoPath = $video !== null ? $this->storeVideo($video, $directory) : null;

        try {
            return DB::transaction(function () use ($data, $photoPath, $videoPath): BoothSession {
                $this->consumeVoucher($data['voucher_code'] ?? null);

                return BoothSession::query()->create([
                    'photo_path' => $photoPath,
                    'video_path' => $videoPath,
                    'video_status' => $videoPath !== null ? 'ready' : 'none',
                    'photo_mode' => (int) $data['photo_mode'],
                    'frame_id' => (int) $data['frame_id'],
                    'device_id' => $this->normalizeDeviceId($data['device_id'] ?? null),
                    'expires_at' => now()->addDays($this->retentionDays()),
                ]);
            });
        } catch (Throwable $exception) {
            // The filesystem is not transactional: remove anything we already wrote.
            Storage::disk('local')->delete(array_values(array_filter([$photoPath, $videoPath])));
            throw $exception;
        }
    }

    private function storePhoto(UploadedFile $photo, string $directory): string
    {
        $contents = file_get_contents($photo->getRealPath());
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if ($source === false) {
            throw ValidationException::withMessages([
                'photo' => 'Foto tidak dapat dibaca. Coba ambil ulang.',
            ]);
        }

        $width = max(1, imagesx($source));
        $height = max(1, imagesy($source));

        // Flatten alpha onto white so a PNG input becomes a clean JPEG.
        $flattened = imagecreatetruecolor($width, $height);
        if ($flattened === false) {
            imagedestroy($source);
            throw ValidationException::withMessages(['photo' => 'Foto gagal diproses.']);
        }

        $white = imagecolorallocate($flattened, 255, 255, 255);
        imagefilledrectangle($flattened, 0, 0, $width, $height, $white);
        imagecopy($flattened, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($flattened, null, self::JPEG_QUALITY);
        $jpeg = ob_get_clean();

        imagedestroy($source);
        imagedestroy($flattened);

        if (! is_string($jpeg) || $jpeg === '') {
            throw ValidationException::withMessages(['photo' => 'Foto gagal diproses.']);
        }

        $path = $directory.'/'.Str::uuid()->toString().'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }

    private function storeVideo(UploadedFile $video, string $directory): string
    {
        $extension = $this->videoExtension($video);
        $name = Str::uuid()->toString().'.'.$extension;
        $path = $directory.'/'.$name;

        Storage::disk('local')->putFileAs($directory, $video, $name);

        return $path;
    }

    private function videoExtension(UploadedFile $video): string
    {
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($video->getRealPath());

        return match ($mimeType) {
            'video/quicktime' => 'mov',
            'video/webm' => 'webm',
            default => 'mp4',
        };
    }

    private function consumeVoucher(?string $code): void
    {
        if ((int) Setting::get('require_voucher', 0) !== 1) {
            return;
        }

        $normalized = strtoupper(trim((string) $code));

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kode voucher wajib diisi.',
            ]);
        }

        // Single atomic UPDATE: two concurrent requests can never both win.
        $affected = Voucher::query()
            ->where('code', $normalized)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($affected !== 1) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kode voucher tidak valid atau sudah dipakai.',
            ]);
        }
    }

    private function normalizeDeviceId(?string $deviceId): ?string
    {
        $value = trim((string) $deviceId);

        return $value === '' ? null : mb_substr($value, 0, 50);
    }

    private function retentionDays(): int
    {
        return max(1, (int) Setting::get('retention_days', 7));
    }
}
