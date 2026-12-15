<?php

namespace App\Http\Controllers;

use App\Models\BoothSession;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadController extends Controller
{
    /** Invalid-code attempts allowed per IP per hour. */
    private const INVALID_CODE_LIMIT = 30;

    private const INVALID_CODE_DECAY_SECONDS = 3600;

    public function show(Request $request, string $code): View|Response
    {
        $session = $this->sessionFor($code);

        if ($session === null) {
            return $this->invalidCode($request);
        }

        if ($this->isExpired($session)) {
            return $this->expiredPage();
        }

        if (! Storage::disk('local')->exists($session->photo_path)) {
            return $this->errorPage(
                404,
                'Foto tidak ditemukan',
                'File foto untuk sesi ini sudah tidak tersedia.',
            );
        }

        return view('download.show', [
            'session' => $session,
            'businessName' => $this->businessName(),
            'expiresAt' => $session->expires_at?->copy()->locale('id')->translatedFormat('j F Y') ?? '-',
            'photoUrl' => route('download.photo', ['code' => $session->code]),
            'photoPreviewUrl' => route('download.photo.preview', ['code' => $session->code]),
            'videoUrl' => route('download.video', ['code' => $session->code]),
            'videoStatus' => $this->videoStatus($session),
        ]);
    }

    public function photo(Request $request, string $code): StreamedResponse|Response
    {
        $session = $this->sessionFor($code);

        if ($session === null) {
            return $this->invalidCode($request);
        }

        if ($this->isExpired($session)) {
            return $this->expiredPage();
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($session->photo_path)) {
            return $this->errorPage(
                404,
                'Foto tidak ditemukan',
                'File foto untuk sesi ini sudah tidak tersedia.',
            );
        }

        $session->increment('photo_downloads');

        return $disk->download(
            $session->photo_path,
            'photobooth-'.$session->code.'.jpg',
            [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'private, no-store, max-age=0',
            ],
        );
    }

    public function photoPreview(Request $request, string $code): StreamedResponse|Response
    {
        $session = $this->sessionFor($code);

        if ($session === null) {
            return $this->invalidCode($request);
        }

        if ($this->isExpired($session)) {
            return $this->expiredPage();
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($session->photo_path)) {
            return $this->errorPage(
                404,
                'Foto tidak ditemukan',
                'File foto untuk sesi ini sudah tidak tersedia.',
            );
        }

        return $disk->response(
            $session->photo_path,
            'photobooth-'.$session->code.'.jpg',
            [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'private, max-age=300',
            ],
        );
    }

    public function video(Request $request, string $code): StreamedResponse|Response
    {
        $session = $this->sessionFor($code);

        if ($session === null) {
            return $this->invalidCode($request);
        }

        if ($this->isExpired($session)) {
            return $this->expiredPage();
        }

        $status = $this->videoStatus($session);

        if ($status !== 'ready' || $session->video_path === null) {
            return $this->errorPage(
                404,
                'Video tidak tersedia',
                'Video untuk sesi ini tidak tersedia. Foto tetap bisa diunduh.',
            );
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($session->video_path)) {
            return $this->errorPage(
                404,
                'Video tidak ditemukan',
                'File video untuk sesi ini sudah tidak tersedia.',
            );
        }

        $session->increment('video_downloads');

        $extension = strtolower(pathinfo($session->video_path, PATHINFO_EXTENSION)) ?: 'mp4';

        $contentType = match ($extension) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            default => 'video/mp4',
        };

        return $disk->download(
            $session->video_path,
            'photobooth-'.$session->code.'.'.$extension,
            [
                'Content-Type' => $contentType,
                'Cache-Control' => 'private, no-store, max-age=0',
            ],
        );
    }

    private function sessionFor(string $code): ?BoothSession
    {
        $normalized = strtolower(trim($code));

        if ($normalized === '' || strlen($normalized) > 32) {
            return null;
        }

        return BoothSession::query()->where('code', $normalized)->first();
    }

    private function isExpired(BoothSession $session): bool
    {
        return $session->expires_at === null || $session->expires_at->isPast();
    }

    private function videoStatus(BoothSession $session): string
    {
        // Videos are never converted server-side on this host: a stored file is
        // always downloadable. Older rows may still say "pending"/"failed".
        return $session->video_path !== null ? 'ready' : 'none';
    }

    /**
     * Invalid codes are the only requests that count against the limiter, so
     * normal visitors can reload a valid page as often as they need.
     */
    private function invalidCode(Request $request): Response
    {
        $key = 'download-codes:'.($request->ip() ?: 'guest');

        if (RateLimiter::tooManyAttempts($key, self::INVALID_CODE_LIMIT)) {
            $retryAfter = max(1, RateLimiter::availableIn($key));

            return $this->errorPage(
                429,
                'Terlalu banyak percobaan',
                'Terlalu banyak kode tidak valid. Coba lagi dalam '.max(1, (int) ceil($retryAfter / 60)).' menit.',
            )->header('Retry-After', (string) $retryAfter);
        }

        RateLimiter::hit($key, self::INVALID_CODE_DECAY_SECONDS);

        return $this->errorPage(
            404,
            'Kode tidak ditemukan',
            'Kode unduhan ini tidak valid. Periksa kembali tautan atau QR yang kamu pindai.',
        );
    }

    private function expiredPage(): Response
    {
        return $this->errorPage(
            410,
            'Tautan sudah kedaluwarsa',
            'Masa berlaku tautan ini sudah habis. Silakan hubungi operator untuk sesi baru.',
        );
    }

    private function errorPage(int $status, string $title, string $message): Response
    {
        return response()->view('download.error', [
            'status' => $status,
            'title' => $title,
            'message' => $message,
            'businessName' => $this->businessName(),
        ], $status);
    }

    private function businessName(): string
    {
        $name = trim((string) Setting::get('business_name', 'Nama Usaha'));

        return $name !== '' ? $name : 'Nama Usaha';
    }
}
