<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Index\EntryIndex;
use Illuminate\Console\Command;

/**
 * Removes the Crom index from the cache. It is rebuilt on the next request.
 */
class IndexClearCommand extends Command
{
    protected $signature = 'crom:index:clear';

    protected $description = 'Clear the Crom index';

    public function handle(EntryIndex $index): int
    {
        $index->clear();

        $this->components->info('Crom index cleared.');

        return self::SUCCESS;
    }
}
