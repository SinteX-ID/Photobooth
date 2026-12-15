<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Health report for cPanel cron: proves that schedule:run is writing its
 * heartbeat, that the database queue is reachable, and that the worker has no
 * backlog. Exit code is non-zero when the heartbeat is stale so a cron mailer
 * surfaces the failure.
 */
class CronCheck extends Command
{
    /** @var string */
    protected $signature = 'booth:cron-check
        {--max-age=5 : Maximum heartbeat age in minutes}
        {--json : Print machine-readable JSON only}';

    /** @var string */
    protected $description = 'Report queue and scheduler health (use it to verify cPanel cron).';

    public function handle(): int
    {
        $maxAgeSeconds = max(1, (int) $this->option('max-age')) * 60;

        $report = [
            'php_binary' => PHP_BINARY,
            'php_version' => PHP_VERSION,
            'timezone' => date_default_timezone_get(),
            'database' => null,
            'pending_jobs' => null,
            'failed_jobs' => null,
            'last_heartbeat' => null,
            'heartbeat_age_seconds' => null,
            'storage_writable' => is_writable(storage_path('app/private')),
            'views_writable' => is_writable(storage_path('framework/views')),
            'bootstrap_cache_writable' => is_writable(base_path('bootstrap/cache')),
            'disabled_functions' => (string) ini_get('disable_functions'),
            'error' => null,
        ];

        try {
            $connection = DB::connection();

            $report['database'] = $connection->getDriverName().' '.$connection->getServerVersion();
            $report['pending_jobs'] = DB::table('jobs')->count();
            $report['failed_jobs'] = DB::table('failed_jobs')->count();

            $heartbeat = $this->heartbeat();

            if ($heartbeat !== null) {
                $report['last_heartbeat'] = $heartbeat->toIso8601String();
                $report['heartbeat_age_seconds'] = (int) abs(now()->diffInSeconds($heartbeat));
            }
        } catch (Throwable $exception) {
            $report['error'] = $exception->getMessage();
        }

        $report['healthy'] = $report['error'] === null
            && $report['heartbeat_age_seconds'] !== null
            && $report['heartbeat_age_seconds'] <= $maxAgeSeconds;

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->render($report, $maxAgeSeconds);
        }

        return $report['healthy'] ? self::SUCCESS : self::FAILURE;
    }

    private function heartbeat(): ?Carbon
    {
        $raw = Setting::get('scheduler_last_run_at');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function render(array $report, int $maxAgeSeconds): void
    {
        $this->table(['Check', 'Value'], [
            ['PHP binary', (string) $report['php_binary']],
            ['PHP version', (string) $report['php_version']],
            ['Timezone', (string) $report['timezone']],
            ['Database', (string) ($report['database'] ?? 'unreachable')],
            ['Pending jobs', $report['pending_jobs'] ?? 'n/a'],
            ['Failed jobs', $report['failed_jobs'] ?? 'n/a'],
            ['Last scheduler heartbeat', $report['last_heartbeat'] ?? 'never'],
            ['Heartbeat age', $report['heartbeat_age_seconds'] !== null
                ? $report['heartbeat_age_seconds'].'s (limit '.$maxAgeSeconds.'s)'
                : 'n/a'],
            ['Storage writable', $report['storage_writable'] ? 'yes' : 'no'],
            ['Views writable', $report['views_writable'] ? 'yes' : 'no'],
            ['Bootstrap cache writable', $report['bootstrap_cache_writable'] ? 'yes' : 'no'],
            ['Disabled functions', $report['disabled_functions'] !== '' ? $report['disabled_functions'] : '(none)'],
        ]);

        if ($report['error'] !== null) {
            $this->error('Database error: '.$report['error']);
        }

        if ($report['healthy']) {
            $this->info('Cron is healthy: the scheduler heartbeat is fresh.');

            return;
        }

        $this->error('Cron is NOT healthy. Run `php artisan schedule:run` manually and check the cPanel cron job.');
    }
}
