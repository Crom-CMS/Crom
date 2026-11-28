<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Sites\Sites;
use Crom\Support\Files;
use Crom\Support\FrontMatter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Reads and writes entry Markdown files ("{date}.{slug}.md" or "{slug}.md").
 * Multi-site layout: content/collections/{collection}/{site}/…
 */
class EntryFiles
{
    private const SYSTEM_KEYS = ['id', 'status', 'date', 'parent', 'order', 'blueprint', 'slug', 'site', 'origin'];

    /** @var array<string, array{mtime: int, record: array}> */
    private array $memo = [];

    public function __construct(private readonly string $contentPath) {}

    public function directory(string $collection, ?string $site = null): string
    {
        $base = $this->contentPath.'/collections/'.Files::safeHandle($collection);

        if ($site !== null && app(Sites::class)->usesSiteFolders()) {
            return $base.'/'.Files::safeHandle($site);
        }

        return $base;
    }

    /**
     * @return array<string, int> absolute path => mtime
     */
    public function scan(string $collection): array
    {
        $files = [];
        clearstatcache();
        $base = $this->contentPath.'/collections/'.Files::safeHandle($collection);

        foreach (glob($base.'/*.md') ?: [] as $path) {
            $files[$path] = (int) filemtime($path);
        }

        foreach (glob($base.'/*/*.md') ?: [] as $path) {
            $files[$path] = (int) filemtime($path);
        }

        return $files;
    }

    /**
     * Parse a file into a full record (including the "content" body). Files
     * without an id get one assigned and written back.
     */
    public function read(string $path, Collection $collection): array
    {
        clearstatcache(true, $path);
        $mtime = (int) filemtime($path);

        if (isset($this->memo[$path]) && $this->memo[$path]['mtime'] === $mtime) {
            return $this->memo[$path]['record'];
        }

        [$front, $body] = FrontMatter::parse((string) file_get_contents($path));

        if (empty($front['id'])) {
            $front = ['id' => (string) Str::ulid()] + $front;
            Files::atomicWrite($path, FrontMatter::compose($front, $body));
            $mtime = (int) filemtime($path);
        }

        [$fileDate, $slug] = $this->parseFilename(basename($path, '.md'), $collection->dated());
        $date = $front['date'] ?? $fileDate;

        $data = array_diff_key($front, array_flip(self::SYSTEM_KEYS));

        if (! array_key_exists('content', $data)) {
            $data['content'] = rtrim($body);
        }

        $record = [
            'id' => (string) $front['id'],
            'collection' => $collection->handle(),
            'site' => (string) ($front['site'] ?? $this->siteFromPath($path, $collection->handle()) ?? 'default'),
            'origin' => isset($front['origin']) && $front['origin'] !== '' ? (string) $front['origin'] : null,
            'slug' => $slug,
            'uri' => null,
            'status' => match ($front['status'] ?? 'published') {
                'draft' => 'draft',
                'in_review' => 'in_review',
                default => 'published',
            },
            'date' => $collection->dated() && $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null,
            'parent' => isset($front['parent']) && $front['parent'] !== '' ? (string) $front['parent'] : null,
            'order' => isset($front['order']) && is_numeric($front['order']) ? (int) $front['order'] : null,
            'blueprint' => $front['blueprint'] ?? null,
            'updated_at' => date('Y-m-d H:i:s', $mtime),
            'path' => $path,
            'data' => $data,
        ];

        $this->memo[$path] = ['mtime' => $mtime, 'record' => $record];

        return $record;
    }

    public function pathFor(Entry $entry, Collection $collection): string
    {
        $name = $entry->slug();

        if ($collection->dated() && $entry->date()) {
            $prefix = $entry->hasTime() ? $entry->date()->format('Y-m-d-Hi') : $entry->date()->format('Y-m-d');
            $name = $prefix.'.'.$name;
        }

        $dir = app(Sites::class)->usesSiteFolders()
            ? $this->directory($collection->handle(), $entry->site())
            : $this->directory($collection->handle());

        return $dir.'/'.$name.'.md';
    }

    public function write(Entry $entry, Collection $collection, string $path): void
    {
        $data = $entry->data();
        $body = $data['content'] ?? '';

        if (is_string($body)) {
            unset($data['content']);
        } else {
            $body = '';
        }

        unset($data['site'], $data['origin']);

        $front = array_filter([
            'id' => $entry->id(),
            'title' => $data['title'] ?? null,
            'status' => $entry->status(),
            'date' => $collection->dated() ? $entry->date()?->format($entry->hasTime() ? 'Y-m-d H:i' : 'Y-m-d') : null,
            'parent' => $collection->structured() ? $entry->parent() : null,
            'order' => $collection->structured() ? $entry->order() : null,
            'blueprint' => $entry->blueprintHandle(),
            'site' => app(Sites::class)->enabled() || $entry->site() !== 'default' ? $entry->site() : null,
            'origin' => $entry->originId(),
        ], fn ($value) => $value !== null) + $data;

        Files::atomicWrite($path, FrontMatter::compose($front, (string) $body));
        unset($this->memo[$path]);
    }

    /**
     * @return array{0: ?string, 1: string} [date, slug]
     */
    public function parseFilename(string $name, bool $dated): array
    {
        if ($dated && preg_match('/^(\d{4}-\d{2}-\d{2})(?:-(\d{2})(\d{2}))?\.(.+)$/', $name, $m)) {
            $date = $m[1].(($m[2] ?? '') !== '' ? " {$m[2]}:{$m[3]}" : '');

            return [$date, $m[4]];
        }

        return [null, $name];
    }

    public function forget(string $path): void
    {
        unset($this->memo[$path]);
    }

    private function siteFromPath(string $path, string $collection): ?string
    {
        $base = $this->contentPath.'/collections/'.Files::safeHandle($collection).'/';
        $relative = str_starts_with($path, $base) ? substr($path, strlen($base)) : null;

        if ($relative === null || ! str_contains($relative, '/')) {
            return null;
        }

        return explode('/', $relative, 2)[0] ?: null;
    }
}
