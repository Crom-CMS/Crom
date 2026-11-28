<?php

declare(strict_types=1);

namespace Crom\Jobs;

use Crom\Support\Files;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Persists chunked job state under storage/crom/jobs.
 */
final class JobStore
{
    public function root(): string
    {
        $path = (string) config('crom.jobs.path', storage_path('crom/jobs'));
        if (! is_dir($path)) {
            File::ensureDirectoryExists($path);
        }

        return rtrim($path, '/');
    }

    public function path(string $id): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', $id) ?: 'invalid';

        return $this->root().'/'.$id.'.json';
    }

    public function workdir(string $id): string
    {
        $dir = $this->root().'/'.$id;
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function create(string $type, array $options = []): JobState
    {
        $id = strtolower((string) Str::ulid());
        $now = now()->toIso8601String();
        $state = new JobState(
            id: $id,
            type: $type,
            status: JobState::STATUS_PENDING,
            options: $options,
            workdir: $this->workdir($id),
            createdAt: $now,
            updatedAt: $now,
        );
        $this->save($state);

        return $state;
    }

    public function find(string $id): ?JobState
    {
        $path = $this->path($id);
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? JobState::fromArray($data) : null;
    }

    public function save(JobState $state): void
    {
        $state->updatedAt = now()->toIso8601String();
        Files::atomicWrite($this->path($state->id), json_encode($state->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    public function delete(string $id): void
    {
        @unlink($this->path($id));
        $dir = $this->root().'/'.$id;
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }
    }
}
