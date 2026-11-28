<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Stores\ContentConverter;
use Crom\Stores\Drivers;
use Illuminate\Console\Command;

/**
 * Copies content from the file driver into the database driver (does not change config).
 */
class ExportToDatabaseCommand extends Command
{
    protected $signature = 'crom:export-to-database
        {--only=* : Limit to repositories (collections, globals, taxonomies, navigation, entries, terms, users, submissions, assets)}';

    protected $description = 'Copy Crom content from files into the database tables';

    public function handle(ContentConverter $converter): int
    {
        if (! Drivers::usesDatabase() && ! $this->confirm('No repository is set to database yet. Export anyway?', true)) {
            return self::SUCCESS;
        }

        $this->components->info('Exporting content to the database…');
        $only = array_values(array_filter((array) $this->option('only'), 'is_string'));
        $counts = $converter->toDatabase($only !== [] ? $only : null);

        foreach ($counts as $repo => $count) {
            $this->line(sprintf('  %-14s %d', $repo, $count));
        }

        $this->newLine();
        $this->components->info('Done. Point crom.storage.* (or CROM_STORAGE) at "database" to use the copied data.');

        return self::SUCCESS;
    }
}
