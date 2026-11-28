<?php

declare(strict_types=1);

namespace Crom\Import\Zip;

use Crom\Jobs\ChunkableJob;
use Crom\Jobs\JobState;
use Crom\Stores\ContentConverter;
use Crom\Stores\Drivers;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\File;

/**
 * Import a Crom export zip into the current install (any driver).
 */
final class ContentImporter implements ChunkableJob
{
    public const TYPE = 'content_import';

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

        $zip = (string) ($state->options['zip'] ?? '');
        if ($zip === '' || ! is_file($zip)) {
            throw new \InvalidArgumentException(__('Export zip not found.'));
        }

        $workdir = $state->workdir ?? throw new \RuntimeException('Missing workdir.');
        $extract = $workdir.'/extract';
        File::ensureDirectoryExists($extract);
        SafeZip::extract($zip, $extract);

        $root = $this->findExportRoot($extract);
        $state->cursor = [
            'phase' => 'copy',
            'root' => $root,
            'done' => false,
        ];
        $state->total = 2;
        $state->processed = 0;
        $state->summary['manifest'] = is_file($root.'/manifest.json')
            ? json_decode((string) file_get_contents($root.'/manifest.json'), true)
            : null;
        $state->message = __('Zip extracted.');
    }

    public function chunk(JobState $state, callable $shouldStop): void
    {
        $root = (string) ($state->cursor['root'] ?? '');
        $phase = (string) ($state->cursor['phase'] ?? 'copy');

        if ($phase === 'copy') {
            $this->copyIntoInstall($root);
            $state->bumpProcessed();
            $state->cursor['phase'] = 'load';
            $state->message = __('Files copied.');
            if ($shouldStop()) {
                return;
            }
        }

        $usesDatabase = Drivers::for('entries') === Drivers::DATABASE
            || Drivers::for('users') === Drivers::DATABASE;

        if ($usesDatabase) {
            // Files are now on disk at crom.paths.content — load into DB.
            $this->converter->toDatabase();
        }

        $state->bumpProcessed();
        $state->cursor['phase'] = 'done';
        $state->cursor['done'] = true;
        $state->status = JobState::STATUS_COMPLETED;
        $state->processed = $state->total;
        $state->message = __('Import finished.');
    }

    private function findExportRoot(string $extract): string
    {
        if (is_file($extract.'/manifest.json') || is_dir($extract.'/content')) {
            return $extract;
        }
        foreach (File::directories($extract) as $dir) {
            if (is_file($dir.'/manifest.json') || is_dir($dir.'/content')) {
                return $dir;
            }
        }

        return $extract;
    }

    private function copyIntoInstall(string $root): void
    {
        $contentDest = rtrim((string) config('crom.paths.content'), '/');
        $blueprintsDest = rtrim((string) config('crom.paths.blueprints'), '/');
        $fieldsetsDest = rtrim((string) config('crom.paths.fieldsets'), '/');

        if (is_dir($root.'/content')) {
            File::ensureDirectoryExists($contentDest);
            File::copyDirectory($root.'/content', $contentDest);
        }
        if (is_dir($root.'/blueprints')) {
            File::ensureDirectoryExists($blueprintsDest);
            File::copyDirectory($root.'/blueprints', $blueprintsDest);
        }
        if (is_dir($root.'/fieldsets')) {
            File::ensureDirectoryExists($fieldsetsDest);
            File::copyDirectory($root.'/fieldsets', $fieldsetsDest);
        }
    }
}
