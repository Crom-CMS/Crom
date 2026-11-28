<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Import\Zip\ContentExporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportCommand extends Command
{
    protected $signature = 'crom:export {--path= : Output zip path} {--resume=}';

    protected $description = 'Export all content to a zip (file format, any driver)';

    public function handle(JobRunner $jobs): int
    {
        if ($resume = $this->option('resume')) {
            $state = $jobs->runToCompletion((string) $resume, 10.0);
        } else {
            $state = $jobs->start(ContentExporter::TYPE, []);
            $state = $jobs->runToCompletion($state->id, 10.0);
        }

        if ($state->status !== JobState::STATUS_COMPLETED) {
            $this->error($state->error ?: 'Export failed');

            return self::FAILURE;
        }

        $zip = (string) ($state->summary['zip'] ?? '');
        $dest = (string) ($this->option('path') ?: base_path('crom-export-'.now()->format('YmdHis').'.zip'));
        File::ensureDirectoryExists(dirname($dest));
        File::copy($zip, $dest);
        $this->info('Wrote '.$dest);

        return self::SUCCESS;
    }
}
