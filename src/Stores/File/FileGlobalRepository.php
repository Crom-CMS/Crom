<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\GlobalSet;
use Crom\Contracts\GlobalRepository;
use Crom\Events\GlobalSaved;
use Crom\Sites\Sites;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Collection;

/**
 * Global sets stored as content/globals/{handle}.yaml, or
 * content/globals/{site}/{handle}.yaml when multi-site is on (with fallback to the default site / flat file).
 */
class FileGlobalRepository implements GlobalRepository
{
    public const BUILT_IN = ['seo' => 'SEO'];

    /** @var array<string, array>|null */
    private ?array $cache = null;

    private ?string $cacheSite = null;

    public function __construct(
        private readonly string $contentPath,
        private readonly Dispatcher $events,
    ) {}

    public function all(): Collection
    {
        $sets = new Collection;

        foreach ($this->raw() as $handle => $raw) {
            $sets->put($handle, $this->make($handle, $raw));
        }

        foreach (self::BUILT_IN as $handle => $title) {
            if (! $sets->has($handle)) {
                $sets->put($handle, new GlobalSet($handle, $title, $handle));
            }
        }

        return $sets;
    }

    public function find(string $handle): ?GlobalSet
    {
        $raw = $this->raw()[$handle] ?? null;

        if ($raw !== null) {
            return $this->make($handle, $raw);
        }

        return isset(self::BUILT_IN[$handle]) ? new GlobalSet($handle, self::BUILT_IN[$handle], $handle) : null;
    }

    public function save(GlobalSet $global): GlobalSet
    {
        $contents = array_filter([
            'title' => $global->title(),
            'blueprint' => $global->blueprintHandle() !== $global->handle() ? $global->blueprintHandle() : null,
        ]) + ['data' => $global->data()];

        Files::atomicWrite($this->path($global->handle()), Yaml::dump($contents));
        $this->cache = null;
        $this->cacheSite = null;

        $this->events->dispatch(new GlobalSaved($global));

        return $global;
    }

    public function delete(GlobalSet $global): void
    {
        Files::delete($this->path($global->handle()));
        $this->cache = null;
        $this->cacheSite = null;
    }

    private function make(string $handle, array $raw): GlobalSet
    {
        return new GlobalSet($handle, $raw['title'] ?? self::BUILT_IN[$handle] ?? null, $raw['blueprint'] ?? null, (array) ($raw['data'] ?? []));
    }

    private function raw(): array
    {
        $sites = app(Sites::class);
        $current = $sites->current()->handle();

        if ($this->cache !== null && $this->cacheSite === $current) {
            return $this->cache;
        }

        $default = $sites->default()->handle();
        $merged = [];

        // Flat files (single-site / legacy)
        foreach (glob($this->contentPath.'/globals/*.yaml') ?: [] as $file) {
            $merged[basename($file, '.yaml')] = Yaml::parseFile($file);
        }

        if ($sites->usesSiteFolders()) {
            // Default site overlays flat
            foreach (glob($this->contentPath.'/globals/'.$default.'/*.yaml') ?: [] as $file) {
                $merged[basename($file, '.yaml')] = Yaml::parseFile($file);
            }

            // Current site overlays default when different
            if ($current !== $default) {
                foreach (glob($this->contentPath.'/globals/'.$current.'/*.yaml') ?: [] as $file) {
                    $handle = basename($file, '.yaml');
                    $siteRaw = Yaml::parseFile($file);
                    $base = $merged[$handle] ?? ['data' => []];
                    $merged[$handle] = array_merge($base, $siteRaw, [
                        'data' => array_replace_recursive(
                            (array) ($base['data'] ?? []),
                            (array) ($siteRaw['data'] ?? [])
                        ),
                    ]);
                }
            }
        }

        ksort($merged);

        $this->cacheSite = $current;

        return $this->cache = $merged;
    }

    private function path(string $handle): string
    {
        $sites = app(Sites::class);

        if ($sites->usesSiteFolders()) {
            return $this->contentPath.'/globals/'.Files::safeHandle($sites->current()->handle()).'/'.Files::safeHandle($handle).'.yaml';
        }

        return $this->contentPath.'/globals/'.Files::safeHandle($handle).'.yaml';
    }
}
