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

    /** Days shown in the voucher usage chart. */
    private const USAGE_DAYS = 7;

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
            'vouchersAvailable' => Voucher::query()->whereNull('used_at')->count(),
            'voucherUsage' => $this->voucherUsageSeries(self::USAGE_DAYS),
            'voucherUsageMax' => $this->voucherUsageMax(),
            'diskUsed' => $this->formatBytes($this->sessionsDiskBytes()),
        ]);
    }

    /**
     * Vouchers used per day for the dashboard bars, oldest first.
     *
     * @return list<array{date: string, label: string, total: int}>
     */
    private function voucherUsageSeries(int $days): array
    {
        $start = today()->subDays($days - 1);

        $counts = Voucher::query()
            ->whereNotNull('used_at')
            ->where('used_at', '>=', $start->copy()->startOfDay())
            ->selectRaw('DATE(used_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            $key = $date->toDateString();

            $series[] = [
                'date' => $key,
                'label' => $date->translatedFormat('d M'),
                'total' => (int) ($counts[$key] ?? 0),
            ];
        }

        return $series;
    }

    private function voucherUsageMax(): int
    {
        return max(1, (int) Voucher::query()
            ->whereDate('used_at', '>=', today()->subDays(self::USAGE_DAYS - 1))
            ->selectRaw('COUNT(*) as total')
            ->groupByRaw('DATE(used_at)')
            ->pluck('total')
            ->max());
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
