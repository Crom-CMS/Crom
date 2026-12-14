<?php

declare(strict_types=1);

namespace Crom\Index;

use Crom\Content\Collection;
use Crom\Contracts\CollectionRepository;
use Crom\Routing\UriBuilder;
use Crom\Stores\File\EntryFiles;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The Crom index: a cached map of every entry file's queryable fields, per collection.
 *
 * Records hold queryable data including a plain-text, length-capped copy of
 * Markdown/HTML bodies (`content` and rich_text fields). When watching is enabled,
 * file mtimes are compared on first access in a request and only changed files are re-read.
 */
class EntryIndex
{
    private const VERSION = 3;

    /** Characters kept for indexed body/text fields. */
    public const BODY_LIMIT = 8000;

    /** @var array<string, array{config: string, files: array<string, int>, entries: array<string, array>}> */
    private array $loaded = [];

    /** @var array<string, string>|null site\0uri => id */
    private ?array $uriMap = null;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly EntryFiles $files,
        private readonly UriBuilder $uris,
        private readonly CacheFactory $cache,
        private readonly ?string $store,
        private readonly bool $watch,
    ) {}

    /**
     * @return array<string, array> records keyed by id
     */
    public function records(string $collection): array
    {
        $records = $this->load($collection)['entries'] ?? [];

        // Localizations store only their overrides; queries must see inherited values.
        foreach ($records as $id => $record) {
            $origin = $record['origin'] ?? null;

            if ($origin && isset($records[$origin])) {
                $records[$id]['data'] = array_replace((array) $records[$origin]['data'], (array) $record['data']);
            }
        }

        return $records;
    }

    /**
     * @return array<string, array>
     */
    public function all(): array
    {
        $records = [];

        foreach ($this->collections->all()->keys() as $handle) {
            $records += $this->records($handle);
        }

        return $records;
    }

    public function locate(string $id): ?array
    {
        foreach ($this->collections->all()->keys() as $handle) {
            if (isset($this->records($handle)[$id])) {
                return $this->loaded[$handle]['entries'][$id];
            }
        }

        return null;
    }

    public function locateByUri(string $uri, ?string $site = null): ?array
    {
        $site ??= 'default';

        if ($this->uriMap === null) {
            $this->uriMap = [];
            $statuses = [];

            foreach ($this->all() as $id => $record) {
                $recordUri = $record['uri'];

                if ($recordUri === null) {
                    continue;
                }

                $key = ($record['site'] ?? 'default')."\0".$recordUri;

                if (! isset($this->uriMap[$key]) || ($statuses[$key] === 'draft' && $record['status'] === 'published')) {
                    $this->uriMap[$key] = $id;
                    $statuses[$key] = $record['status'];
                }
            }
        }

        $id = $this->uriMap[$site."\0".$uri] ?? null;

        return $id ? $this->locate($id) : null;
    }

    /**
     * Insert or replace a record (from a fresh read of its file) and persist the index.
     */
    public function put(array $record): void
    {
        $handle = $record['collection'];
        $index = $this->load($handle);

        $index['entries'][$record['id']] = $this->indexable($record);
        $index['files'][$record['path']] = (int) filemtime($record['path']);

        $this->store($handle, $index);
    }

    public function forgetCollection(string $collection): void
    {
        unset($this->loaded[$collection]);
        $this->uriMap = null;
        $this->cacheStore()->forget($this->key($collection));
    }

    public function forget(string $collection, string $id): void
    {
        $index = $this->load($collection);

        if (isset($index['entries'][$id])) {
            unset($index['files'][$index['entries'][$id]['path']], $index['entries'][$id]);
            $this->store($collection, $index);
        }
    }

    /**
     * Rebuild from scratch. Returns the number of indexed entries.
     */
    public function rebuild(?string $collection = null): int
    {
        $handles = $collection ? [$collection] : $this->collections->all()->keys()->all();
        $count = 0;

        foreach ($handles as $handle) {
            $model = $this->collections->find($handle);

            if ($model) {
                $index = $this->build($model, $this->emptyIndex($model));
                $this->store($handle, $index);
                $count += count($index['entries']);
            }
        }

        return $count;
    }

    public function clear(): void
    {
        foreach ($this->collections->all()->keys() as $handle) {
            $this->cacheStore()->forget($this->key($handle));
        }

        $this->loaded = [];
        $this->uriMap = null;
    }

    private function load(string $handle): array
    {
        if (isset($this->loaded[$handle])) {
            return $this->loaded[$handle];
        }

        $collection = $this->collections->find($handle);

        if (! $collection) {
            return ['config' => '', 'files' => [], 'entries' => []];
        }

        $cached = $this->cacheStore()->get($this->key($handle));
        $fresh = is_array($cached) && ($cached['config'] ?? null) === $this->configHash($collection);

        if (! $fresh) {
            $index = $this->build($collection, $this->emptyIndex($collection));
            $this->store($handle, $index);

            return $index;
        }

        if ($this->watch) {
            $updated = $this->build($collection, $cached);

            if ($updated !== $cached) {
                $this->store($handle, $updated);

                return $updated;
            }
        }

        return $this->loaded[$handle] = $cached;
    }

    /**
     * Bring an index up to date with the files on disk, re-reading only changed files.
     */
    private function build(Collection $collection, array $index): array
    {
        $current = $this->files->scan($collection->handle());
        $changed = false;

        foreach ($index['files'] as $path => $mtime) {
            if (! isset($current[$path])) {
                $index['entries'] = array_filter($index['entries'], fn ($r) => $r['path'] !== $path);
                unset($index['files'][$path]);
                $changed = true;
            }
        }

        foreach ($current as $path => $mtime) {
            if (($index['files'][$path] ?? null) === $mtime) {
                continue;
            }

            $index['entries'] = array_filter($index['entries'], fn ($r) => $r['path'] !== $path);
            $record = $this->indexable($this->files->read($path, $collection));

            if (! isset($index['entries'][$record['id']])) {
                $index['entries'][$record['id']] = $record;
            }

            $index['files'][$path] = (int) filemtime($path);
            $changed = true;
        }

        if ($changed) {
            $index['entries'] = $this->computeUris($collection, $index['entries']);
        }

        return $index;
    }

    private function computeUris(Collection $collection, array $entries): array
    {
        $resolved = [];

        $resolve = function (string $id, array $stack = []) use (&$resolve, &$resolved, $entries, $collection): ?string {
            if (array_key_exists($id, $resolved)) {
                return $resolved[$id];
            }

            $record = $entries[$id];
            $parentUri = null;
            $parent = $record['parent'];

            if ($collection->structured() && $parent && isset($entries[$parent]) && ! in_array($parent, $stack, true)) {
                $parentUri = $resolve($parent, [...$stack, $id]);
            }

            return $resolved[$id] = $this->uris->build($collection, [
                'id' => $id,
                'slug' => $record['slug'],
                'date' => $record['date'],
                'parent' => $collection->structured() ? $parent : null,
                'site' => $record['site'] ?? null,
                'data' => $record['data'],
            ], $parentUri);
        };

        foreach ($entries as $id => $record) {
            $entries[$id]['uri'] = $resolve((string) $id);
        }

        return $entries;
    }

    private function store(string $handle, array $index): void
    {
        $collection = $this->collections->find($handle);

        if ($collection) {
            $index['entries'] = $this->computeUris($collection, $index['entries']);
        }

        $this->loaded[$handle] = $index;
        $this->uriMap = null;
        $this->cacheStore()->forever($this->key($handle), $index);
    }

    private function emptyIndex(Collection $collection): array
    {
        return ['config' => $this->configHash($collection), 'files' => [], 'entries' => []];
    }

    /**
     * Keep a searchable plain-text body; drop oversized HTML from rich text fields.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function indexable(array $record): array
    {
        $data = (array) ($record['data'] ?? []);

        foreach ($data as $key => $value) {
            if (! is_string($value)) {
                continue;
            }

            if ($key === 'content' || str_contains($value, '<') || strlen($value) > self::BODY_LIMIT) {
                $data[$key] = self::plainBody($value);
            }
        }

        $record['data'] = $data;

        return $record;
    }

    public static function plainBody(string $value): string
    {
        $plain = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;
        $plain = trim($plain);

        return mb_strlen($plain) > self::BODY_LIMIT
            ? mb_substr($plain, 0, self::BODY_LIMIT)
            : $plain;
    }

    private function configHash(Collection $collection): string
    {
        return md5(self::VERSION.json_encode($collection->config()));
    }

    private function key(string $handle): string
    {
        return 'crom.index.entries.'.$handle;
    }

    private function cacheStore(): Cache
    {
        return $this->cache->store($this->store);
    }
}
