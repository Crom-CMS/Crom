<?php

declare(strict_types=1);

namespace Crom\Git;

use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Thin Symfony Process wrapper for git invocations inside the configured repo.
 */
final class GitProcess
{
    public function __construct(
        private readonly GitEnvironment $environment,
    ) {}

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     */
    public function run(array $args, ?string $cwd = null, array $env = [], ?float $timeout = 60): Process
    {
        $binary = $this->environment->binary();
        if ($binary === null) {
            throw new \RuntimeException('Git binary is not available.');
        }

        $cwd ??= (string) config('crom.git.path', base_path());
        $process = new Process(array_merge([$binary], $args), $cwd, $env === [] ? null : $env, null, $timeout);
        $process->run();

        return $process;
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     */
    public function mustRun(array $args, ?string $cwd = null, array $env = [], ?float $timeout = 60): Process
    {
        $process = $this->run($args, $cwd, $env, $timeout);
        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $process;
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     */
    public function output(array $args, ?string $cwd = null, array $env = []): string
    {
        return trim($this->mustRun($args, $cwd, $env)->getOutput());
    }
}
