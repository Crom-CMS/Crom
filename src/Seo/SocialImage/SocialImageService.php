<?php

declare(strict_types=1);

namespace Crom\Seo\SocialImage;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\AssetRepository;
use Crom\Resources\Resource;
use Crom\Sites\Sites;
use Crom\Support\Files;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Resolves, caches and invalidates generated Open Graph images.
 */
final class SocialImageService
{
    public function __construct(
        private readonly SocialImageGenerator $generator,
        private readonly SocialImageTemplate $templates,
        private readonly AssetRepository $assets,
        private readonly Sites $sites,
    ) {}

    public function enabled(): bool
    {
        return $this->templates->enabled() && extension_loaded('gd');
    }

    /**
     * Public URL for an entry OG image.
     */
    public function entryUrl(Entry $entry): string
    {
        $site = $entry->site() ?: $this->sites->default()->handle();

        return URL::to('/!/crom/og/'.$site.'/'.$entry->id().'.png');
    }

    public function termUrl(Term $term): string
    {
        $site = $term->site() ?: $this->sites->default()->handle();

        return URL::to('/!/crom/og/'.$site.'/term/'.$term->taxonomyHandle().'/'.$term->slug().'.png');
    }

    public function resourceUrl(Resource $resource, Model $model): string
    {
        $site = $this->sites->default()->handle();

        return URL::to('/!/crom/og/'.$site.'/resource/'.$resource->handle().'/'.$model->getKey().'.png');
    }

    public function cachePathForEntry(Entry $entry): string
    {
        return $this->cacheDir().'/entry/'.$this->safe($entry->site() ?: 'default').'/'.$this->safe((string) $entry->id()).'.png';
    }

    public function cachePathForTerm(Term $term): string
    {
        return $this->cacheDir().'/term/'.$this->safe($term->site() ?: 'default').'/'.$this->safe($term->taxonomyHandle()).'/'.$this->safe($term->slug()).'.png';
    }

    public function cachePathForResource(Resource $resource, Model $model): string
    {
        return $this->cacheDir().'/resource/'.$this->safe($resource->handle()).'/'.$this->safe((string) $model->getKey()).'.png';
    }

    public function ensureEntry(Entry $entry, bool $force = false): string
    {
        $path = $this->cachePathForEntry($entry);
        $collection = $entry->collectionHandle();
        $fingerprint = $this->contentFingerprint($entry->title(), $collection, $this->entryImagePath($entry));

        if (! $force && $this->isFresh($path, $fingerprint)) {
            return $path;
        }

        $png = $this->generator->render(
            $entry->title(),
            $this->templates->forCollection($collection),
            $this->entryImagePath($entry),
        );
        $this->store($path, $png, $fingerprint);

        return $path;
    }

    public function ensureTerm(Term $term, bool $force = false): string
    {
        $path = $this->cachePathForTerm($term);
        $fingerprint = $this->contentFingerprint($term->title(), null, null);

        if (! $force && $this->isFresh($path, $fingerprint)) {
            return $path;
        }

        $png = $this->generator->render($term->title(), $this->templates->forCollection(null), null);
        $this->store($path, $png, $fingerprint);

        return $path;
    }

    public function ensureResource(Resource $resource, Model $model, bool $force = false): string
    {
        $path = $this->cachePathForResource($resource, $model);
        $title = $resource->titleOf($model);
        $fingerprint = $this->contentFingerprint($title, 'resource:'.$resource->handle(), null);

        if (! $force && $this->isFresh($path, $fingerprint)) {
            return $path;
        }

        $png = $this->generator->render($title, $this->templates->forCollection(null), null);
        $this->store($path, $png, $fingerprint);

        return $path;
    }

    public function invalidateEntry(Entry $entry): void
    {
        $this->forget($this->cachePathForEntry($entry));
    }

    public function invalidateTerm(Term $term): void
    {
        $this->forget($this->cachePathForTerm($term));
    }

    public function invalidateResource(Resource $resource, Model $model): void
    {
        $this->forget($this->cachePathForResource($resource, $model));
    }

    /**
     * Drop every cached OG image (e.g. when seo global template settings change).
     */
    public function flush(): void
    {
        $dir = $this->cacheDir();
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
    }

    public function previewPng(string $title, ?string $collection = null, ?string $entryImage = null): string
    {
        return $this->generator->render($title, $this->templates->forCollection($collection), $entryImage);
    }

    private function entryImagePath(Entry $entry): ?string
    {
        foreach ($entry->blueprint()->fields() as $field) {
            if ($field->type() !== 'assets' || str_starts_with($field->handle(), 'seo.')) {
                continue;
            }
            foreach ((array) $entry->get($field->handle()) as $path) {
                $asset = is_string($path) ? $this->assets->find($path) : null;
                if ($asset?->isImage() && $asset->extension() !== 'svg') {
                    return $asset->path();
                }
            }
        }

        return null;
    }

    private function contentFingerprint(string $title, ?string $collection, ?string $entryImage): string
    {
        return sha1(json_encode([
            'title' => $title,
            'image' => $entryImage,
            'template' => $this->templates->fingerprint($collection),
            'w' => SocialImageGenerator::WIDTH,
            'h' => SocialImageGenerator::HEIGHT,
        ], JSON_THROW_ON_ERROR));
    }

    private function isFresh(string $path, string $fingerprint): bool
    {
        if (! is_file($path) || ! is_file($path.'.meta')) {
            return false;
        }

        $meta = json_decode((string) file_get_contents($path.'.meta'), true);

        return is_array($meta) && ($meta['fingerprint'] ?? null) === $fingerprint;
    }

    private function store(string $path, string $png, string $fingerprint): void
    {
        Files::atomicWrite($path, $png);
        Files::atomicWrite($path.'.meta', json_encode([
            'fingerprint' => $fingerprint,
            'generated_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR));
    }

    private function forget(string $path): void
    {
        foreach ([$path, $path.'.meta'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function cacheDir(): string
    {
        return (string) config('crom.seo.og_cache_path', storage_path('crom/og'));
    }

    private function safe(string $value): string
    {
        return Str::slug($value, '-') ?: 'x';
    }
}
