<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Guards the shared-hosting constraint: cPanel/CloudLinux disables process and
 * mail functions, and the app must never need symlinks (no storage:link) or
 * runtime ini changes.
 *
 * Scans app/, routes/, config/, database/ and resources/. Tests and scripts are
 * exempt, because they may legitimately inspect or simulate these calls.
 */
class ForbiddenFunctionsTest extends TestCase
{
    /** @var list<string> */
    private const SCANNED_DIRECTORIES = [
        'app',
        'routes',
        'config',
        'database',
        'resources',
    ];

    /**
     * Pattern => human readable reason.
     *
     * @var array<string, string>
     */
    private const FORBIDDEN = [
        '/\bexec\s*\(/' => 'exec() is disabled on the host',
        '/\bshell_exec\s*\(/' => 'shell_exec() is disabled on the host',
        '/\bsystem\s*\(/' => 'system() is disabled on the host',
        '/\bpassthru\s*\(/' => 'passthru() is disabled on the host',
        '/\bpopen\s*\(/' => 'popen() is disabled on the host',
        '/\bproc_open\s*\(/' => 'proc_open() is disabled on the host',
        '/\bescapeshellarg\s*\(/' => 'escapeshellarg() is disabled on the host',
        '/\bescapeshellcmd\s*\(/' => 'escapeshellcmd() is disabled on the host',
        '/\bmail\s*\(/' => 'mail() is disabled on the host (use a queue-based mailer)',
        '/\bsymlink\s*\(/' => 'symlink() is unavailable (no storage:link)',
        '/\bini_set\s*\(/' => 'ini_set() must not be used at runtime',
        '/\bini_alter\s*\(/' => 'ini_alter() must not be used at runtime',
        '/Symfony\\\\Component\\\\Process/' => 'Symfony Process cannot spawn processes on the host',
    ];

    public function test_no_forbidden_functions_in_application_code(): void
    {
        $violations = [];

        foreach (self::SCANNED_DIRECTORIES as $directory) {
            $path = base_path($directory);

            if (! is_dir($path)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
            ) as $file) {
                if (! $file->isFile() || $file->getSize() > 1024 * 1024) {
                    continue;
                }

                $contents = @file_get_contents($file->getPathname());

                if ($contents === false || $contents === '') {
                    continue;
                }

                foreach (self::FORBIDDEN as $pattern => $reason) {
                    if (! preg_match($pattern, $contents)) {
                        continue;
                    }

                    $violations[] = sprintf(
                        '%s: %s',
                        str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()),
                        $reason,
                    );
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Forbidden calls found in application code:\n- ".implode("\n- ", $violations),
        );
    }
}
