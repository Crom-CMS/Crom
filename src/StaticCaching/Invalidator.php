<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\EntryRepository;
use Crom\Events\AssetDeleted;
use Crom\Events\AssetSaved;
use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Events\GlobalSaved;
use Crom\Events\MenuDeleted;
use Crom\Events\MenuSaved;
use Crom\Events\RedirectSaved;
use Crom\Events\ResourceDeleted;
use Crom\Events\ResourceSaved;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Resources\ResourceManager;
use Crom\Sites\Sites;

/**
 * Clears static pages when content changes.
 */
final class Invalidator
{
    public function __construct(
        private readonly StaticCache $cache,
        private readonly EntryRepository $entries,
        private readonly Sites $sites,
    ) {}

    public function handleEntrySaved(EntrySaved $event): void
    {
        $this->invalidateEntry($event->entry);
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        $this->invalidateEntry($event->entry);
    }

    public function handleTermSaved(TermSaved $event): void
    {
        $this->invalidateTerm($event->term);
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        $this->invalidateTerm($event->term);
    }

    public function handleGlobalSaved(GlobalSaved $event): void
    {
        $this->invalidateByConfig('globals');
    }

    public function handleMenuSaved(MenuSaved $event): void
    {
        $this->invalidateByConfig('navigation');
    }

    public function handleMenuDeleted(MenuDeleted $event): void
    {
        $this->invalidateByConfig('navigation');
    }

    public function handleAssetSaved(AssetSaved $event): void
    {
        $this->invalidateByConfig('assets');
    }

    public function handleAssetDeleted(AssetDeleted $event): void
    {
        $this->invalidateByConfig('assets');
    }

    public function handleRedirectSaved(RedirectSaved $event): void
    {
        $this->invalidateByConfig('redirects');
    }

    public function handleResourceSaved(ResourceSaved $event): void
    {
        $this->invalidateResource($event->handle, $event->model);
    }

    public function handleResourceDeleted(ResourceDeleted $event): void
    {
        $this->invalidateResource($event->handle, $event->model);
    }

    private function invalidateResource(string $handle, \Illuminate\Database\Eloquent\Model $model): void
    {
        if (! $this->cache->enabled()) {
            return;
        }

        $resource = app(ResourceManager::class)->find($handle);
        if ($resource && ($url = $resource->url($model))) {
            $this->cache->forget($url);
        }

        $rules = (array) config('crom.static_caching.invalidation.resources', []);
        $rule = $rules[$handle] ?? null;
        if (! is_array($rule)) {
            return;
        }

        foreach ((array) ($rule['urls'] ?? []) as $pattern) {
            $pattern = (string) $pattern;
            if ($pattern === '') {
                continue;
            }
            if (str_contains($pattern, '*')) {
                $this->cache->forgetMatching($pattern);
            } else {
                $this->cache->forget($pattern);
            }
        }
    }

    private function invalidateEntry(Entry $entry): void
    {
        if (! $this->cache->enabled()) {
            return;
        }

        foreach ($this->urlsForEntry($entry) as $url) {
            $this->cache->forget($url);
        }

        $this->applyCollectionRules($entry->collectionHandle());
    }

    private function invalidateTerm(Term $term): void
    {
        if (! $this->cache->enabled()) {
            return;
        }

        if ($url = $term->url()) {
            $this->cache->forget($url);
        }

        foreach ($term->taxonomy()?->collections() ?? [] as $collection) {
            $this->applyCollectionRules((string) $collection);
        }
    }

    private function invalidateByConfig(string $key): void
    {
        if (! $this->cache->enabled()) {
            return;
        }

        $mode = strtolower((string) config("crom.static_caching.invalidation.{$key}", 'flush'));

        if ($mode === 'flush' || $mode === '') {
            $this->cache->flush();
        }
    }

    private function applyCollectionRules(string $collection): void
    {
        $rules = (array) config('crom.static_caching.invalidation.collections', []);
        $rule = $rules[$collection] ?? null;
        if (! is_array($rule)) {
            return;
        }

        foreach ((array) ($rule['urls'] ?? []) as $pattern) {
            $pattern = (string) $pattern;
            if ($pattern === '') {
                continue;
            }
            if (str_contains($pattern, '*')) {
                $this->cache->forgetMatching($pattern);
            } else {
                $this->cache->forget($pattern);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function urlsForEntry(Entry $entry): array
    {
        $urls = [];

        if ($entry->url()) {
            $urls[] = $entry->url();
        }

        $origin = $entry->originId()
            ? ($this->entries->find((string) $entry->originId()) ?? $entry)
            : $entry;

        if ($this->sites->enabled()) {
            foreach ($this->sites->all() as $site) {
                $localized = $origin->id() === $entry->id() && $origin->site() === $site->handle()
                    ? $origin
                    : $origin->localization($site->handle());

                if ($localized === null && $origin->site() === $site->handle()) {
                    $localized = $origin;
                }

                if ($localized?->url()) {
                    $urls[] = $localized->url();
                }
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }
}
