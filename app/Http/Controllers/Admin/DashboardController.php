<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoothSession;
use App\Models\Voucher;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    /** Private-disk folder that holds every session's photo/video. */
    private const SESSIONS_DIRECTORY = 'sessions';

    public function index(): View
    {
        $sessions = BoothSession::query();

        return view('admin.dashboard', [
            'sessionsToday' => (clone $sessions)->whereDate('created_at', today())->count(),
            'sessionsTotal' => (clone $sessions)->count(),
            'totalPrints' => (int) (clone $sessions)->sum('print_count'),
            'totalDownloads' => (int) (clone $sessions)->sum('photo_downloads')
                + (int) (clone $sessions)->sum('video_downloads'),
            'vouchersToday' => Voucher::query()->whereDate('used_at', today())->count(),
            'diskUsed' => $this->formatBytes($this->sessionsDiskBytes()),
        ]);
    }

    /**
     * Human readable size without depending on the intl extension.
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        if ($unit === 0) {
            return $bytes.' B';
        }

        $formatted = rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');

        return $formatted.' '.$units[$unit];
    }

    private function sessionsDiskBytes(): int
    {
        $disk = Storage::disk('local');

        if (! $disk->directoryExists(self::SESSIONS_DIRECTORY)) {
            return 0;
        }

        $bytes = 0;

        foreach ($disk->allFiles(self::SESSIONS_DIRECTORY) as $file) {
            $bytes += (int) $disk->size($file);
        }

        return $bytes;
    }
}
