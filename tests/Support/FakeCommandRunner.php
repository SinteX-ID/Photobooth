<?php

namespace Tests\Support;

use App\Support\CommandRunner;

/**
 * Records every process invocation and fakes ffmpeg/ffprobe results, so the
 * normalization job can be tested without the real binaries.
 */
class FakeCommandRunner implements CommandRunner
{
    /** @var list<array{command: list<string>, timeout: int}> */
    public array $calls = [];

    public int $ffmpegExitCode = 0;

    public int $probeExitCode = 0;

    public string $probeJson = '{"streams":[{"codec_name":"h264"}],"format":{"duration":"12.5"}}';

    public string $errorOutput = 'boom';

    public bool $writeOutput = true;

    /**
     * @param  list<string>  $command
     * @return array{exit_code: int, output: string, error_output: string}
     */
    public function run(array $command, int $timeout): array
    {
        $this->calls[] = ['command' => $command, 'timeout' => $timeout];

        if (in_array('ffmpeg', $command, true)) {
            if ($this->ffmpegExitCode === 0 && $this->writeOutput) {
                file_put_contents((string) end($command), 'FAKE-MP4');
            }

            return [
                'exit_code' => $this->ffmpegExitCode,
                'output' => '',
                'error_output' => $this->ffmpegExitCode === 0 ? '' : $this->errorOutput,
            ];
        }

        return [
            'exit_code' => $this->probeExitCode,
            'output' => $this->probeJson,
            'error_output' => $this->probeExitCode === 0 ? '' : $this->errorOutput,
        ];
    }

    /**
     * @return list<string>|null
     */
    public function commandContaining(string $binary): ?array
    {
        foreach ($this->calls as $call) {
            if (in_array($binary, $call['command'], true)) {
                return $call['command'];
            }
        }

        return null;
    }
}
