<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Asset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Storage for assets (files on a Laravel disk plus sidecar metadata).
 */
interface AssetRepository
{
    /**
     * @return Collection<int, Asset>
     */
    public function in(string $folder = ''): Collection;

    /**
     * @return array<int, string> folder paths directly inside $folder
     */
    public function folders(string $folder = ''): array;

    public function find(string $path): ?Asset;

    public function findByUrl(string $url): ?Asset;

    public function upload(UploadedFile $file, string $folder = ''): Asset;

    public function save(Asset $asset): Asset;

    public function delete(Asset $asset): void;

    public function createFolder(string $path): string;

    public function deleteFolder(string $path): void;
}
