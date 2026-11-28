<?php

declare(strict_types=1);

namespace Crom\Backup;

use Crom\Import\Zip\ContentExporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Creates, lists, prunes, downloads and restores site backups outside the web root.
 */
final class BackupManager
{
    public function __construct(private readonly JobRunner $jobs) {}

    public function enabled(): bool
    {
        return (bool) config('crom.backups.enabled', true);
    }

    public function directory(): string
    {
        $path = (string) config('crom.backups.path', storage_path('crom/backups'));
        // Never store under public/
        $public = realpath(public_path()) ?: public_path();
        $real = $path;
        if (str_starts_with($path, $public) || str_contains($path, '/public/')) {
            $path = storage_path('crom/backups');
        }
        File::ensureDirectoryExists($path);

        return rtrim($path, '/');
    }

    /**
     * @return list<array{name: string, path: string, size: int, modified: int}>
     */
    public function list(): array
    {
        $dir = $this->directory();
        $files = [];
        foreach (File::files($dir) as $file) {
            if ($file->getExtension() !== 'zip') {
                continue;
            }
            $files[] = [
                'name' => $file->getFilename(),
                'path' => $file->getPathname(),
                'size' => $file->getSize(),
                'modified' => $file->getMTime(),
            ];
        }
        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    public function create(?string $label = null): string
    {
        if (! SafeZip::available()) {
            throw new \RuntimeException(SafeZip::missingMessage());
        }

        $state = $this->jobs->start(ContentExporter::TYPE, []);
        $state = $this->jobs->runToCompletion($state->id, 10.0);
        if ($state->status !== JobState::STATUS_COMPLETED) {
            throw new \RuntimeException($state->error ?: __('Backup export failed.'));
        }

        $zip = (string) ($state->summary['zip'] ?? '');
        if ($zip === '' || ! is_file($zip)) {
            throw new \RuntimeException(__('Backup zip was not created.'));
        }

        $name = 'crom-backup-'.now()->format('Y-m-d-His').'-'.Str::lower((string) Str::ulid());
        if ($label) {
            $name .= '-'.Str::slug($label);
        }
        $name .= '.zip';
        $dest = $this->directory().'/'.$name;

        // Optionally include assets by re-packing.
        if ((bool) config('crom.backups.include_assets', true)) {
            $this->appendAssets($zip, $dest);
        } else {
            File::move($zip, $dest);
        }

        $this->prune();

        return $dest;
    }

    public function delete(string $name): void
    {
        $path = $this->safePath($name);
        if (is_file($path)) {
            File::delete($path);
        }
    }

    public function path(string $name): string
    {
        return $this->safePath($name);
    }

    /**
     * Restore from a backup zip. Creates an automatic safety backup first.
     */
    public function restore(string $name, bool $safetyBackup = true): void
    {
        $path = $this->safePath($name);
        if (! is_file($path)) {
            throw new \InvalidArgumentException(__('Backup not found.'));
        }

        if ($safetyBackup) {
            try {
                $this->create('pre-restore');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $state = $this->jobs->start(\Crom\Import\Zip\ContentImporter::TYPE, ['zip' => $path]);
        $state = $this->jobs->runToCompletion($state->id, 10.0);
        if ($state->status !== JobState::STATUS_COMPLETED) {
            throw new \RuntimeException($state->error ?: __('Restore failed.'));
        }
    }

    public function prune(): int
    {
        $keep = max(1, (int) config('crom.backups.retention', 7));
        $files = $this->list();
        $removed = 0;
        foreach (array_slice($files, $keep) as $file) {
            File::delete($file['path']);
            $removed++;
        }

        return $removed;
    }

    private function safePath(string $name): string
    {
        $name = basename($name);
        if (! str_ends_with($name, '.zip') || str_contains($name, '..')) {
            throw new \InvalidArgumentException(__('Invalid backup name.'));
        }

        return $this->directory().'/'.$name;
    }

    private function appendAssets(string $sourceZip, string $destZip): void
    {
        File::copy($sourceZip, $destZip);
        $assetsPath = storage_path('app/public/'.trim((string) config('crom.assets.path', 'assets'), '/'));
        if (! is_dir($assetsPath)) {
            return;
        }
        $zip = new ZipArchive;
        if ($zip->open($destZip) !== true) {
            return;
        }
        SafeZip::addDirectory($zip, $assetsPath, 'crom-export/assets');
        $zip->close();
    }
}
