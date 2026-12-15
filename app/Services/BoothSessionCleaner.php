<?php

namespace App\Services;

use App\Models\BoothSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes booth sessions in the only safe order: files first, then rows.
 *
 * The filesystem has no transaction, so a row must never disappear while its
 * photo/video still exists (that would leak storage forever). Missing files are
 * skipped so a half-cleaned session can still be removed.
 */
class BoothSessionCleaner
{
    /**
     * @param  iterable<BoothSession>  $sessions
     * @return array{files:int,rows:int}
     */
    public function delete(iterable $sessions, bool $dryRun = false): array
    {
        /** @var Collection<int, BoothSession> $models */
        $models = collect($sessions)->filter(
            fn (mixed $session): bool => $session instanceof BoothSession,
        )->values();

        $disk = Storage::disk('local');
        $files = 0;

        foreach ($models as $session) {
            foreach ([$session->photo_path, $session->video_path] as $path) {
                if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
                    continue;
                }

                if (! $dryRun) {
                    $disk->delete($path);
                }

                $files++;
            }
        }

        if ($dryRun) {
            return ['files' => $files, 'rows' => $models->count()];
        }

        $ids = $models->pluck('id')->all();

        if ($ids === []) {
            return ['files' => $files, 'rows' => 0];
        }

        $rows = DB::transaction(
            fn (): int => BoothSession::query()->whereIn('id', $ids)->delete(),
        );

        return ['files' => $files, 'rows' => $rows];
    }
}
