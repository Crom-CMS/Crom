<?php

declare(strict_types=1);

namespace Crom\Git;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Detects whether Git integration can run on this host (proc_open + git binary).
 */
final class GitEnvironment
{
    private ?bool $available = null;

    private ?string $binary = null;

    private ?string $disableReason = null;

    public function available(): bool
    {
        $this->detect();

        return (bool) $this->available;
    }

    public function binary(): ?string
    {
        $this->detect();

        return $this->binary;
    }

    public function disableReason(): ?string
    {
        $this->detect();

        return $this->disableReason;
    }

    /**
     * Force a detection result (tests).
     */
    public function force(?bool $available, ?string $reason = null, ?string $binary = null): void
    {
        $this->available = $available;
        $this->disableReason = $reason;
        $this->binary = $binary;
    }

    public function reset(): void
    {
        $this->available = null;
        $this->binary = null;
        $this->disableReason = null;
    }

    private function detect(): void
    {
        if ($this->available !== null) {
            return;
        }

        if (! function_exists('proc_open')) {
            $this->available = false;
            $this->disableReason = __('The proc_open PHP function is disabled on this host, so Git commands cannot run.');

            return;
        }

        $configured = (string) config('crom.git.binary', 'git');
        $found = (new ExecutableFinder)->find($configured) ?: (is_executable($configured) ? $configured : null);

        if ($found === null) {
            $this->available = false;
            $this->disableReason = __('The git binary was not found. Install Git or set crom.git.binary.');

            return;
        }

        try {
            $process = new Process([$found, '--version']);
            $process->setTimeout(5);
            $process->run();
            if (! $process->isSuccessful()) {
                $this->available = false;
                $this->disableReason = __('The git binary could not be executed.');

                return;
            }
        } catch (\Throwable $e) {
            $this->available = false;
            $this->disableReason = $e->getMessage();

            return;
        }

        $this->binary = $found;
        $this->available = true;
        $this->disableReason = null;
    }
}
