<?php

declare(strict_types=1);

namespace Crom\Seo\Health;

/**
 * Request-scoped flag: health scans must not write static cache, 404 logs or analytics.
 */
final class ScanContext
{
    private bool $active = false;

    public function run(callable $callback): mixed
    {
        $previous = $this->active;
        $this->active = true;

        try {
            return $callback();
        } finally {
            $this->active = $previous;
        }
    }

    public function active(): bool
    {
        return $this->active;
    }
}
