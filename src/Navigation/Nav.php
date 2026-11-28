<?php

declare(strict_types=1);

namespace Crom\Navigation;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\TermRepository;
use Illuminate\Support\Collection;

/**
 * Builds navigation trees from menus (content/navigation) or from collections:
 * the page tree for structured collections, a flat list in the collection's sort order otherwise.
 * Only published entries are included; children of drafts are hidden with them.
 */
class Nav
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly MenuRepository $menus,
        private readonly TermRepository $terms,
    ) {}

    /**
     * The menu with this handle, or else the collection's navigation.
     * Depth defaults to the whole menu, or one level for a collection.
     *
     * @return Collection<int, NavItem>
     */
    public function for(string $handle, ?int $depth = null, ?string $currentUri = null, bool $includeHome = true): Collection
    {
        if ($menu = $this->menus->find($handle)) {
            return $this->menu($menu, $depth, $currentUri);
        }

        return $this->build($handle, $depth ?? 1, $currentUri, $includeHome);
    }

    /**
     * @return Collection<int, NavItem>
     */
    public function build(string $collection, int $depth = 1, ?string $currentUri = null, bool $includeHome = true): Collection
    {
        $model = $this->collections->find($collection);

        if (! $model) {
            return collect();
        }

        $query = $this->entries->query()->whereCollection($collection)->where('status', Entry::PUBLISHED);
        $entries = $model->structured() ? $query->orderBy('order')->get() : $query->get();

        $currentUri ??= $this->currentUri();
        $byParent = [];

        foreach ($entries as $entry) {
            if (! $includeHome && $entry->url() === '/') {
                continue;
            }

            $parent = $model->structured() ? (string) $entry->parent() : '';
            $byParent[$parent][] = $entry;
        }

        return $this->branch($byParent, '', 1, max(1, $depth), $currentUri);
    }

    /**
     * Items of a menu. Links to missing or unpublished entries and to missing terms
     * are left out, with their children.
     *
     * @return Collection<int, NavItem>
     */
    public function menu(Menu $menu, ?int $depth = null, ?string $currentUri = null): Collection
    {
        $entryIds = [];
        $termSlugs = [];

        $collect = function (array $items) use (&$collect, &$entryIds, &$termSlugs): void {
            foreach ($items as $item) {
                if (is_string($item['entry'] ?? null)) {
                    $entryIds[] = $item['entry'];
                } elseif (is_string($item['term'] ?? null) && str_contains($item['term'], Menu::TERM_SEPARATOR)) {
                    [$taxonomy, $slug] = explode(Menu::TERM_SEPARATOR, $item['term'], 2);
                    $termSlugs[$taxonomy][] = $slug;
                }

                $collect($item['children'] ?? []);
            }
        };
        $collect($menu->tree());

        $entries = $entryIds === [] ? collect() : $this->entries->findMany(array_values(array_unique($entryIds)))
            ->filter(fn (Entry $entry) => $entry->published())
            ->keyBy(fn (Entry $entry) => $entry->id());

        $terms = [];

        foreach ($termSlugs as $taxonomy => $slugs) {
            foreach ($this->terms->findMany($taxonomy, array_values(array_unique($slugs))) as $term) {
                $terms[$taxonomy.Menu::TERM_SEPARATOR.$term->slug()] = $term;
            }
        }

        $maxDepth = $depth ?? $menu->maxDepth() ?? PHP_INT_MAX;

        return $this->menuBranch($menu->tree(), 1, max(1, $maxDepth), $currentUri ?? $this->currentUri(), $entries->all(), $terms);
    }

    /**
     * @param  array<string, Entry>  $entries
     * @param  array<string, Term>  $terms
     * @return Collection<int, NavItem>
     */
    private function menuBranch(array $items, int $level, int $maxDepth, string $currentUri, array $entries, array $terms): Collection
    {
        $branch = collect();

        foreach ($items as $item) {
            $entry = isset($item['entry']) ? ($entries[$item['entry']] ?? null) : null;
            $term = isset($item['term']) ? ($terms[$item['term']] ?? null) : null;

            if ((isset($item['entry']) && ! $entry) || (isset($item['term']) && ! $term)) {
                continue;
            }

            $children = $level < $maxDepth
                ? $this->menuBranch($item['children'] ?? [], $level + 1, $maxDepth, $currentUri, $entries, $terms)
                : collect();

            $url = $entry || $term ? null : (isset($item['url']) ? (string) $item['url'] : null);
            $title = isset($item['title']) ? (string) $item['title'] : null;
            $data = array_diff_key($item, array_flip(['entry', 'term', 'url', 'title', 'children']));

            $href = $url ?? $entry?->url() ?? $term?->url();
            [$isCurrent, $isActive] = $this->state($href, $currentUri, $children);

            $branch->push(new NavItem($entry, $level, $isCurrent, $isActive, $children, $term, $title, $url, $data));
        }

        return $branch;
    }

    /**
     * @return Collection<int, NavItem>
     */
    private function branch(array $byParent, string $parent, int $level, int $maxDepth, string $currentUri): Collection
    {
        return collect($byParent[$parent] ?? [])->map(function (Entry $entry) use ($byParent, $level, $maxDepth, $currentUri) {
            $children = $level < $maxDepth
                ? $this->branch($byParent, (string) $entry->id(), $level + 1, $maxDepth, $currentUri)
                : collect();

            [$isCurrent, $isActive] = $this->state($entry->url(), $currentUri, $children);

            return new NavItem($entry, $level, $isCurrent, $isActive, $children);
        })->values();
    }

    /**
     * Whether a link is the current page, and whether it's active (current, an ancestor
     * by URL, or the parent of an active item).
     *
     * @param  Collection<int, NavItem>  $children
     * @return array{0: bool, 1: bool}
     */
    private function state(?string $url, string $currentUri, Collection $children): array
    {
        $path = $this->localPath($url);
        $isCurrent = $path !== null && $path === $currentUri;
        $isActive = $isCurrent
            || ($path !== null && $path !== '/' && str_starts_with($currentUri, rtrim($path, '/').'/'))
            || $children->contains(fn (NavItem $child) => $child->isActive);

        return [$isCurrent, $isActive];
    }

    /**
     * The path of a link on this site ("/about", or an absolute URL on the current host), else null.
     */
    private function localPath(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $path = (string) parse_url($url, PHP_URL_PATH);
        } elseif (preg_match('#^(https?:)?//#i', $url) && parse_url($url, PHP_URL_HOST) === request()->getHost()) {
            $path = (string) parse_url($url, PHP_URL_PATH);
        } else {
            return null;
        }

        return '/'.trim($path, '/');
    }

    private function currentUri(): string
    {
        return '/'.ltrim(request()->path(), '/');
    }
}
