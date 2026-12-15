<?php

namespace App\Console\Commands;

use App\Models\BoothSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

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

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $disk = Storage::disk('local');

        $sessions = 0;
        $files = 0;

        BoothSession::query()
            ->expired()
            ->chunkById(200, function ($batch) use ($disk, $dryRun, &$sessions, &$files): void {
                foreach ($batch as $session) {
                    foreach ([$session->photo_path, $session->video_path] as $path) {
                        if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
                            continue;
                        }

                        if (! $dryRun) {
                            $disk->delete($path);
                        }

                        $files++;
                    }

                    if (! $dryRun) {
                        $session->delete();
                    }

                    $sessions++;
                }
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
