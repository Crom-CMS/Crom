<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Import\Csv\CsvImporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Illuminate\Console\Command;

class ImportCsvCommand extends Command
{
    protected $signature = 'crom:import:csv
        {file : CSV path}
        {--target=collection : collection or resource}
        {--handle= : Collection or resource handle}
        {--mode=create : create, update, or upsert}
        {--match-on=slug}
        {--delimiter=,}
        {--mapping= : JSON object field=>column}
        {--dry-run}
        {--resume=}';

    protected $description = 'Import a CSV into a collection or resource';

    public function handle(JobRunner $jobs): int
    {
        if ($resume = $this->option('resume')) {
            $state = $jobs->runToCompletion((string) $resume, 8.0);
            $this->info($state->status.' '.$state->percent().'%');

            return $state->status === JobState::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
        }

        $mapping = [];
        if ($raw = $this->option('mapping')) {
            $mapping = json_decode((string) $raw, true) ?: [];
        }

        $state = $jobs->start(CsvImporter::TYPE, [
            'path' => (string) $this->argument('file'),
            'target' => (string) $this->option('target'),
            'handle' => (string) $this->option('handle'),
            'mode' => (string) $this->option('mode'),
            'match_on' => (string) $this->option('match-on'),
            'delimiter' => (string) $this->option('delimiter'),
            'mapping' => $mapping,
            'dry_run' => (bool) $this->option('dry-run'),
        ]);

        $state = $jobs->runToCompletion($state->id, 8.0);
        $this->info($state->status.' '.$state->percent().'% — '.$state->message);
        foreach ($state->errors as $error) {
            $this->warn(($error['row'] ?? '?').': '.$error['message']);
        }

        return $state->status === JobState::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
    }
}
