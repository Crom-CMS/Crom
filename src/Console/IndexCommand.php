<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Contracts\EntryRepository;
use Illuminate\Console\Command;

/**
 * Rebuilds the Crom index (file driver) or recomputes URIs (database driver).
 */
class IndexCommand extends Command
{
    protected $signature = 'crom:index {collection? : Only rebuild this collection}';

    protected $description = 'Rebuild the Crom index and entry URIs';

    public function handle(EntryRepository $entries): int
    {
        $count = $entries->rebuild($this->argument('collection'));

        $this->components->info("Indexed {$count} entries.");

        return self::SUCCESS;
    }
}
