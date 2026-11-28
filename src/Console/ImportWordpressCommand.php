<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Import\WordPress\WordPressImportJob;
use Crom\Import\WordPress\WxRReader;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Illuminate\Console\Command;

class ImportWordpressCommand extends Command
{
    protected $signature = 'crom:import:wordpress
        {file : Path to WXR XML}
        {--posts-collection=blog}
        {--pages-collection=pages}
        {--content-format=rich_text : rich_text or markdown}
        {--uploads= : Local wp-content/uploads path}
        {--download-images : Fetch missing images over HTTP}
        {--dry-run : Summarise without writing}
        {--resume= : Resume a job id}';

    protected $description = 'Import a WordPress WXR export (chunked / resumable)';

    public function handle(JobRunner $jobs, WxRReader $reader): int
    {
        if ($resume = $this->option('resume')) {
            $state = $jobs->runToCompletion((string) $resume, 8.0);
            $this->renderState($state);

            return $state->status === JobState::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
        }

        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error('File not found: '.$file);

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $summary = $reader->summarize($file);
            $this->table(['Key', 'Value'], collect($summary)->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'yes' : 'no') : $v])->all());
        }

        $state = $jobs->start(WordPressImportJob::TYPE, [
            'wxr' => $file,
            'posts_collection' => (string) $this->option('posts-collection'),
            'pages_collection' => (string) $this->option('pages-collection'),
            'content_format' => (string) $this->option('content-format'),
            'uploads_path' => (string) ($this->option('uploads') ?: ''),
            'download_images' => (bool) $this->option('download-images'),
            'dry_run' => (bool) $this->option('dry-run'),
        ]);

        $this->info('Job '.$state->id);
        $state = $jobs->runToCompletion($state->id, 8.0);
        $this->renderState($state);

        return $state->status === JobState::STATUS_COMPLETED ? self::SUCCESS : self::FAILURE;
    }

    private function renderState(JobState $state): void
    {
        $this->line('Status: '.$state->status.' ('.$state->percent().'%)');
        if ($state->message) {
            $this->line($state->message);
        }
        if ($state->error) {
            $this->error($state->error);
        }
        if ($state->errors !== []) {
            $this->warn(count($state->errors).' row errors');
        }
    }
}
