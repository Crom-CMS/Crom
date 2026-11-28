<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;
use Crom\Events\AssetDeleted;
use Crom\Events\AssetSaved;
use Crom\Support\Files;
use Crom\Support\InvalidPathException;
use Crom\Support\UploadGuard;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Assets on a Laravel disk; metadata in crom_assets (binaries stay on disk).
 */
class DatabaseAssetRepository implements AssetRepository
{
    public function __construct(
        private readonly FilesystemFactory $filesystems,
        private readonly string $diskName,
        private readonly string $root,
        private readonly array $allowedExtensions,
        private readonly Dispatcher $events,
        private readonly ConnectionInterface $connection,
    ) {}

    public function disk(): Filesystem
    {
        return $this->filesystems->disk($this->diskName);
    }

    public function in(string $folder = ''): Collection
    {
        $folder = Files::safeRelative($folder);

        return (new Collection($this->disk()->files($this->absolute($folder))))
            ->reject(fn (string $file) => str_starts_with(basename($file), '.'))
            ->map(fn (string $file) => $this->make($this->relative($file)))
            ->sortBy(fn (Asset $asset) => strtolower($asset->filename()))
            ->values();
    }

    public function folders(string $folder = ''): array
    {
        $folder = Files::safeRelative($folder);

        return (new Collection($this->disk()->directories($this->absolute($folder))))
            ->reject(fn (string $dir) => str_starts_with(basename($dir), '.'))
            ->map(fn (string $dir) => $this->relative($dir))
            ->sort()
            ->values()
            ->all();
    }

    public function find(string $path): ?Asset
    {
        try {
            $path = Files::safeRelative($path);
        } catch (InvalidPathException) {
            return null;
        }

        if ($path === '' || ! $this->disk()->exists($this->absolute($path))) {
            return null;
        }

        return $this->make($path);
    }

    public function findByUrl(string $url): ?Asset
    {
        $base = rtrim($this->disk()->url($this->root), '/').'/';

        foreach ([$base, (string) parse_url($base, PHP_URL_PATH)] as $prefix) {
            if ($prefix !== '' && str_starts_with($url, $prefix)) {
                return $this->find(rawurldecode(substr($url, strlen($prefix))));
            }
        }

        return $this->find($url);
    }

    public function upload(UploadedFile $file, string $folder = ''): Asset
    {
        $folder = Files::safeRelative($folder);
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        UploadGuard::assertAllowed($file, array_map('strtolower', $this->allowedExtensions));

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
        $filename = $base.'.'.$extension;
        $counter = 1;

        while ($this->disk()->exists($this->absolute(ltrim($folder.'/'.$filename, '/')))) {
            $filename = $base.'-'.$counter++.'.'.$extension;
        }

        $absoluteFolder = $this->absolute($folder);
        if (UploadGuard::isSvg($extension, $file->getMimeType())) {
            $contents = UploadGuard::sanitizeSvg((string) file_get_contents($file->getRealPath()));
            $this->disk()->put(ltrim($absoluteFolder.'/'.$filename, '/'), $contents);
            $mime = UploadGuard::safeSvgContentType();
        } else {
            $this->disk()->putFileAs($absoluteFolder, $file, $filename);
            $mime = $file->getMimeType();
        }

        $meta = [
            'size' => $file->getSize(),
            'mime' => $mime,
        ];

        if (in_array($extension, Asset::IMAGE_EXTENSIONS, true) && $extension !== 'svg' && ($dimensions = @getimagesize($file->getRealPath()))) {
            $meta['width'] = $dimensions[0];
            $meta['height'] = $dimensions[1];
        }

        return $this->save(new Asset(ltrim($folder.'/'.$filename, '/'), '', $meta));
    }

    public function save(Asset $asset): Asset
    {
        $meta = array_filter($asset->data(), fn ($value) => $value !== null && $value !== '');
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $values = [
            'data' => json_encode($meta),
            'updated_at' => $now,
        ];

        if ($this->table()->where('path', $asset->path())->exists()) {
            $this->table()->where('path', $asset->path())->update($values);
        } else {
            $this->table()->insert(['path' => $asset->path(), 'created_at' => $now] + $values);
        }

        $asset = $this->make($asset->path());
        $this->events->dispatch(new AssetSaved($asset));

        return $asset;
    }

    public function delete(Asset $asset): void
    {
        $this->disk()->delete($this->absolute($asset->path()));
        $this->table()->where('path', $asset->path())->delete();
        $this->events->dispatch(new AssetDeleted($asset));
    }

    public function createFolder(string $path): string
    {
        $segments = array_map(fn ($s) => Str::slug($s) ?: 'folder', explode('/', Files::safeRelative($path)));
        $path = implode('/', array_filter($segments));

        if ($path === '') {
            throw new InvalidPathException(__('Invalid folder name.'));
        }

        $this->disk()->makeDirectory($this->absolute($path));

        return $path;
    }

    public function deleteFolder(string $path): void
    {
        $path = Files::safeRelative($path);

        if ($path === '') {
            throw new InvalidPathException(__('The root folder cannot be deleted.'));
        }

        if ($this->in($path)->isNotEmpty() || $this->folders($path) !== []) {
            throw new InvalidPathException(__('Only empty folders can be deleted.'));
        }

        $this->disk()->deleteDirectory($this->absolute($path));
    }

    public function extensionAllowed(string $extension): bool
    {
        return in_array(strtolower($extension), array_map('strtolower', $this->allowedExtensions), true);
    }

    /**
     * All meta rows (for converters).
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function allMeta(): Collection
    {
        return $this->table()->get()->mapWithKeys(
            fn (object $row) => [$row->path => json_decode((string) $row->data, true) ?: []],
        );
    }

    private function make(string $path): Asset
    {
        $row = $this->table()->where('path', $path)->first();
        $meta = $row ? (json_decode((string) $row->data, true) ?: []) : [];

        return new Asset($path, $this->disk()->url($this->absolute($path)), $meta);
    }

    private function absolute(string $path): string
    {
        return trim($this->root.'/'.$path, '/');
    }

    private function relative(string $path): string
    {
        $root = trim($this->root, '/');

        return ltrim($root === '' ? $path : (string) Str::after($path, $root.'/'), '/');
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_assets');
    }
}
