<?php

namespace App\Support;

use Symfony\Component\Process\Process;

class SymfonyCommandRunner implements CommandRunner
{
    /**
     * @param  list<string>  $command
     * @return array{exit_code: int, output: string, error_output: string}
     */
    public function run(array $command, int $timeout): array
    {
        $process = new Process($command);
        $process->setTimeout($timeout);
        $process->run();

        return [
            'exit_code' => $process->getExitCode() ?? -1,
            'output' => $process->getOutput(),
            'error_output' => $process->getErrorOutput(),
        ];
    }
}
