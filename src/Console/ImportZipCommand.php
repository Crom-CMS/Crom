<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Import\Zip\ContentImporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Illuminate\Console\Command;

class ImportZipCommand extends Command
{
    protected $signature = 'crom:import:zip {file : Export zip} {--resume=}';

    protected $description = 'Import a Crom export zip into this install';

    public function handle(JobRunner $jobs): int
    {
        if ($resume = $this->option('resume')) {
            $state = $jobs->runToCompletion((string) $resume, 10.0);
        } else {
            $state = $jobs->start(ContentImporter::TYPE, ['zip' => (string) $this->argument('file')]);
            $state = $jobs->runToCompletion($state->id, 10.0);
        }

        $this->info($state->status.' — '.$state->message);

        return $state->status === JobState::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
    }
}
