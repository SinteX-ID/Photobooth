<?php

namespace App\Console\Commands;

use App\Models\BoothSession;
use App\Services\BoothSessionCleaner;
use Illuminate\Console\Command;

/**
 * Removes expired sessions and their files. Scheduled through
 * Schedule::call() because the host cannot spawn processes.
 */
class PruneExpiredSessions extends Command
{
    /** @var string */
    protected $signature = 'booth:prune-expired {--dry-run : Report what would be deleted}';

    /** @var string */
    protected $description = 'Delete expired booth sessions and their stored files.';

    public function handle(BoothSessionCleaner $cleaner): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $sessions = 0;
        $files = 0;

        BoothSession::query()
            ->expired()
            ->chunkById(200, function ($batch) use ($cleaner, $dryRun, &$sessions, &$files): void {
                $result = $cleaner->delete($batch, $dryRun);

                $sessions += $result['rows'];
                $files += $result['files'];
            });

        $this->info(sprintf(
            '%s %d session(s) and %d file(s).',
            $dryRun ? 'Would delete' : 'Deleted',
            $sessions,
            $files,
        ));

        return self::SUCCESS;
    }
}
