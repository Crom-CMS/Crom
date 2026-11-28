<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Facades\Crom;
use Crom\Sites\Sites;
use Crom\Stores\Drivers;
use Crom\Stores\File\EntryFiles;
use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Convert a single-site content tree into the multi-site folder layout.
 */
class MultisiteCommand extends Command
{
    protected $signature = 'crom:multisite
        {--site=default : Site handle to assign to existing content}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Move flat content into per-site folders and set site values (idempotent)';

    public function handle(Sites $sites, CollectionRepository $collections, EntryFiles $files): int
    {
        $handle = (string) $this->option('site');
        $dry = (bool) $this->option('dry-run');

        if ($sites->enabled() && ! $sites->find($handle)) {
            $this->error("Unknown site [{$handle}]. Configure it under crom.sites first.");

            return self::FAILURE;
        }

        if (! $sites->enabled()) {
            $this->warn('crom.sites is empty. Configure sites in config/crom.php, then re-run. Assigning handle "'.$handle.'" to files anyway.');
        }

        $moved = 0;

        foreach ($collections->all() as $collection) {
            $base = config('crom.paths.content').'/collections/'.$collection->handle();
            $target = $base.'/'.$handle;

            if (! is_dir($base)) {
                continue;
            }

            if (is_dir($target) && count(glob($base.'/*.md') ?: []) === 0) {
                $this->line("{$collection->handle()}: already using site folders (idempotent).");

                continue;
            }

            foreach (glob($base.'/*.md') ?: [] as $path) {
                $dest = $target.'/'.basename($path);

                if ($dry) {
                    $this->line("[dry-run] {$path} → {$dest}");
                    $moved++;

                    continue;
                }

                File::ensureDirectoryExists($target);

                if (is_file($dest)) {
                    $this->warn("Skip existing {$dest}");

                    continue;
                }

                rename($path, $dest);
                $record = $files->read($dest, $collection);
                $entry = Crom::entry($record['id']);

                if ($entry) {
                    $entry->setSite($handle)->save();
                }

                $moved++;
            }
        }

        if (Drivers::for('entries') === Drivers::DATABASE) {
            $count = app(EntryRepository::class)->query()->whereSite('*')->get()->each(function ($entry) use ($handle, $dry) {
                if ($entry->site() !== $handle && ! $dry) {
                    $entry->setSite($handle)->save();
                }
            })->count();
            $this->info("Database entries considered: {$count}");
        }

        $this->info(($dry ? '[dry-run] ' : '')."Processed {$moved} file(s) into site [{$handle}].");

        if (! $dry) {
            $this->call('crom:index');
        }

        return self::SUCCESS;
    }
}
