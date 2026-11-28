<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Search\SearchManager;
use Illuminate\Console\Command;

class SearchUpdateCommand extends Command
{
    protected $signature = 'crom:search:update {index? : Index handle (default: all)}';

    protected $description = 'Rebuild one or all Crom search indexes';

    public function handle(SearchManager $search): int
    {
        if (! $search->enabled()) {
            $this->warn('No search indexes are configured in crom.search.indexes.');

            return self::SUCCESS;
        }

        $index = $this->argument('index');
        $count = $search->rebuild($index ? (string) $index : null);
        $this->info("Indexed {$count} documents.");

        return self::SUCCESS;
    }
}
