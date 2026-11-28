<?php

declare(strict_types=1);

namespace Crom\Import\Zip;

use Crom\Jobs\ChunkableJob;
use Crom\Jobs\JobState;
use Crom\Stores\ContentConverter;
use Crom\Stores\Drivers;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Export all content to a zip in the file-driver format (works from either driver).
 */
final class ContentExporter implements ChunkableJob
{
    public const TYPE = 'content_export';

    public function __construct(private readonly ContentConverter $converter) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function prepare(JobState $state): void
    {
        if (! SafeZip::available()) {
            throw new \RuntimeException(SafeZip::missingMessage());
        }

        $workdir = $state->workdir ?? throw new \RuntimeException('Missing workdir.');
        File::ensureDirectoryExists($workdir.'/staging');
        $state->cursor = ['phase' => 'stage', 'done' => false];
        $state->total = 2;
        $state->processed = 0;
        $state->message = __('Preparing export…');
    }

    public function chunk(JobState $state, callable $shouldStop): void
    {
        $workdir = $state->workdir ?? '';
        $staging = $workdir.'/staging';
        $phase = (string) ($state->cursor['phase'] ?? 'stage');

        if ($phase === 'stage') {
            $this->stageContent($staging);
            $state->bumpProcessed();
            $state->cursor['phase'] = 'zip';
            $state->message = __('Content staged.');
            if ($shouldStop()) {
                return;
            }
        }

        $zipPath = $workdir.'/export.zip';
        $this->zipStaging($staging, $zipPath);
        $state->summary['zip'] = $zipPath;
        $state->bumpProcessed();
        $state->cursor['phase'] = 'done';
        $state->cursor['done'] = true;
        $state->status = JobState::STATUS_COMPLETED;
        $state->processed = $state->total;
        $state->message = __('Export zip ready.');
    }

    private function stageContent(string $staging): void
    {
        File::cleanDirectory($staging);

        $contentDest = $staging.'/content';
        $blueprintsDest = $staging.'/blueprints';
        $fieldsetsDest = $staging.'/fieldsets';
        File::ensureDirectoryExists($contentDest);
        File::ensureDirectoryExists($blueprintsDest);
        File::ensureDirectoryExists($fieldsetsDest);

        $contentSrc = rtrim((string) config('crom.paths.content'), '/');
        $blueprintsSrc = rtrim((string) config('crom.paths.blueprints'), '/');
        $fieldsetsSrc = rtrim((string) config('crom.paths.fieldsets'), '/');

        // Always start from on-disk content (collections YAML, etc.).
        if (is_dir($contentSrc)) {
            File::copyDirectory($contentSrc, $contentDest);
        }

        $dbOnly = [];
        foreach (ContentConverter::REPOSITORIES as $repo) {
            if (Drivers::for($repo) === Drivers::DATABASE) {
                $dbOnly[] = $repo;
            }
        }

        if ($dbOnly !== []) {
            $original = (string) config('crom.paths.content');
            config(['crom.paths.content' => $contentDest]);
            try {
                $this->converter->toFiles($dbOnly);
            } finally {
                config(['crom.paths.content' => $original]);
            }
        }

        if (is_dir($blueprintsSrc)) {
            File::copyDirectory($blueprintsSrc, $blueprintsDest);
        }
        if (is_dir($fieldsetsSrc)) {
            File::copyDirectory($fieldsetsSrc, $fieldsetsDest);
        }

        File::put($staging.'/manifest.json', json_encode([
            'crom_export' => 1,
            'exported_at' => now()->toIso8601String(),
            'crom_version' => \Crom\Crom::VERSION,
            'source_driver' => Drivers::for('entries'),
        ], JSON_PRETTY_PRINT)."\n");
    }

    private function zipStaging(string $staging, string $zipPath): void
    {
        @unlink($zipPath);
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException(__('Could not create the zip archive.'));
        }
        SafeZip::addDirectory($zip, $staging, 'crom-export');
        $zip->close();
    }
}
