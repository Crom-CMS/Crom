<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Stores\ContentConverter;
use Illuminate\Console\Command;

/**
 * Copies content from the database driver onto disk (does not change config).
 */
class ExportToFilesCommand extends Command
{
    protected $signature = 'crom:export-to-files
        {--only=* : Limit to repositories (collections, globals, taxonomies, navigation, entries, terms, users, submissions, assets)}';

    protected $description = 'Copy Crom content from the database tables into files';

    public function handle(ContentConverter $converter): int
    {
        $this->components->info('Exporting content to files…');
        $only = array_values(array_filter((array) $this->option('only'), 'is_string'));
        $counts = $converter->toFiles($only !== [] ? $only : null);

        foreach ($counts as $repo => $count) {
            $this->line(sprintf('  %-14s %d', $repo, $count));
        }

        $this->newLine();
        $this->components->info('Done. Point crom.storage.* (or CROM_STORAGE) at "file" to use the copied data.');

        return self::SUCCESS;
    }
}
