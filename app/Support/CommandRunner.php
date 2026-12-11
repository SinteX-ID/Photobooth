<?php

namespace App\Support;

interface CommandRunner
{
    /**
     * Run an external command safely (argument array, never a shell string).
     *
     * @param  list<string>  $command
     * @return array{exit_code: int, output: string, error_output: string}
     */
    public function run(array $command, int $timeout): array;
}
