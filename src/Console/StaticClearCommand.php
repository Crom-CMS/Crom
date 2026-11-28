<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\StaticCaching\StaticCache;
use Illuminate\Console\Command;

class StaticClearCommand extends Command
{
    protected $signature = 'crom:static:clear';

    protected $description = 'Clear the Crom static page cache';

    public function handle(StaticCache $cache): int
    {
        if (! $cache->enabled()) {
            $this->warn('Static caching is disabled (crom.static_caching.strategy is null).');

            return self::SUCCESS;
        }

        $before = $cache->count();
        $cache->flush();
        $this->info("Cleared {$before} cached page(s).");

        return self::SUCCESS;
    }
}
