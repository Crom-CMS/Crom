<?php

declare(strict_types=1);

namespace Crom\Git;

/**
 * Exclusive file lock so two requests never run git at the same time.
 */
final class GitLock
{
    /** @var resource|null */
    private $handle = null;

    public function path(): string
    {
        return (string) config('crom.git.lock_path', storage_path('crom/git.lock'));
    }

    public function acquire(?int $timeoutSeconds = null): bool
    {
        $timeoutSeconds ??= (int) config('crom.git.lock_timeout', 15);
        $path = $this->path();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return false;
        }

        $deadline = microtime(true) + max(1, $timeoutSeconds);
        while (microtime(true) < $deadline) {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                $this->handle = $handle;
                fwrite($handle, (string) getmypid());
                fflush($handle);

                return true;
            }
            usleep(50_000);
        }

        fclose($handle);

        return false;
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
