<?php

declare(strict_types=1);

namespace Crom\Seo\Health;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Resources\ResourceManager;
use Crom\Seo\RedirectRepository;
use Crom\Sites\Sites;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Chunked, resumable SEO health scan across sites (entries, terms, routed resources).
 */
final class HealthScanner
{
    public const CHECKS = [
        'title',
        'description',
        'headings',
        'image_alt',
        'broken_links',
        'redirects',
        'orphans',
        'noindex',
        'translations',
        'large_images',
    ];

    public function __construct(
        private readonly HealthReportStore $store,
        private readonly EntryRepository $entries,
        private readonly TermRepository $terms,
        private readonly TaxonomyRepository $taxonomies,
        private readonly MenuRepository $menus,
        private readonly AssetRepository $assets,
        private readonly GlobalRepository $globals,
        private readonly RedirectRepository $redirects,
        private readonly ResourceManager $resources,
        private readonly Sites $sites,
        private readonly PageProbe $probe,
        private readonly ScanContext $context,
    ) {}

    /**
     * Start or resume a scan. Processes up to $chunkSize inventory items then returns.
     *
     * @return array<string, mixed>
     */
    public function tick(?string $site = null, int $chunkSize = 10, bool $restart = false): array
    {
        $report = $this->store->get();

        if ($restart || $report['status'] === 'idle' || $report['status'] === 'done') {
            $inventory = $this->buildInventory($site);
            $report = $this->store->put([
                'status' => 'running',
                'started_at' => now()->toIso8601String(),
                'finished_at' => null,
                'cursor' => 0,
                'total' => count($inventory),
                'site' => $site,
                'inventory' => $inventory,
                'issues' => [],
                'scores' => [],
                'checks_done' => [],
            ]);
        }

        if ($report['status'] !== 'running') {
            return $report;
        }

        $issues = array_map(fn ($row) => HealthIssue::fromArray($row), $report['issues']);
        $cursor = (int) $report['cursor'];
        $inventory = $report['inventory'];
        $end = min(count($inventory), $cursor + max(1, $chunkSize));

        for ($i = $cursor; $i < $end; $i++) {
            $item = $inventory[$i];
            $issues = array_merge($issues, $this->scanItem($item));
        }

        $cursor = $end;
        $done = $cursor >= count($inventory);

        if ($done) {
            $issues = array_merge($issues, $this->scanGlobalChecks($site));
            $ignored = $report['ignored'];
            $issueObjects = $issues;
            $scores = $this->store->scoreSites($issueObjects, $ignored);

            return $this->store->put([
                'status' => 'done',
                'cursor' => $cursor,
                'finished_at' => now()->toIso8601String(),
                'issues' => array_map(fn (HealthIssue $i) => $i->toArray(), $issueObjects),
                'scores' => $scores,
                'checks_done' => self::CHECKS,
            ]);
        }

        return $this->store->put([
            'status' => 'running',
            'cursor' => $cursor,
            'issues' => array_map(fn (HealthIssue $i) => $i->toArray(), $issues),
        ]);
    }

    /**
     * Run until complete (CLI / scheduler).
     *
     * @return array<string, mixed>
     */
    public function runAll(?string $site = null, int $chunkSize = 25): array
    {
        $report = $this->tick($site, $chunkSize, restart: true);
        while (($report['status'] ?? '') === 'running') {
            $report = $this->tick($site, $chunkSize, restart: false);
        }

        return $report;
    }

    /**
     * @return list<array{type: string, site: string, id: string, meta: array<string, mixed>}>
     */
    private function buildInventory(?string $siteFilter): array
    {
        $items = [];
        $siteHandles = $siteFilter
            ? [$siteFilter]
            : $this->sites->all()->map(fn ($s) => $s->handle())->all();

        foreach ($siteHandles as $site) {
            foreach ($this->entries->query()->where('status', Entry::PUBLISHED)->where('site', $site)->get() as $entry) {
                if (! $entry instanceof Entry || $entry->url() === null) {
                    continue;
                }
                if ($entry->get('seo.sitemap_exclude')) {
                    continue;
                }
                $items[] = [
                    'type' => 'entry',
                    'site' => $site,
                    'id' => (string) $entry->id(),
                    'meta' => ['collection' => $entry->collectionHandle()],
                ];
            }

            foreach ($this->taxonomies->all() as $taxonomy) {
                if (! $taxonomy->route()) {
                    continue;
                }
                foreach ($this->terms->all($taxonomy->handle()) as $term) {
                    if (! $term instanceof Term || ! $term->slug()) {
                        continue;
                    }
                    if ($term->site() && $term->site() !== $site) {
                        continue;
                    }
                    $items[] = [
                        'type' => 'term',
                        'site' => $site,
                        'id' => $taxonomy->handle().'::'.$term->slug(),
                        'meta' => ['taxonomy' => $taxonomy->handle(), 'slug' => $term->slug()],
                    ];
                }
            }
        }

        foreach ($this->resources->all() as $resource) {
            if ($resource->route() === null) {
                continue;
            }
            foreach ($resource->query()->limit(500)->get() as $model) {
                /** @var Model $model */
                $items[] = [
                    'type' => 'resource',
                    'site' => $siteFilter ?: $this->sites->default()->handle(),
                    'id' => $resource->handle().':'.$model->getKey(),
                    'meta' => ['resource' => $resource->handle(), 'key' => $model->getKey()],
                ];
            }
        }

        return $items;
    }

    /**
     * @param  array{type: string, site: string, id: string, meta: array<string, mixed>}  $item
     * @return list<HealthIssue>
     */
    private function scanItem(array $item): array
    {
        return match ($item['type']) {
            'entry' => $this->scanEntry($item),
            'term' => $this->scanTerm($item),
            'resource' => $this->scanResource($item),
            default => [],
        };
    }

    /**
     * @param  array{type: string, site: string, id: string, meta: array<string, mixed>}  $item
     * @return list<HealthIssue>
     */
    private function scanEntry(array $item): array
    {
        $entry = $this->entries->find($item['id']);
        if (! $entry || ! $entry->published()) {
            return [];
        }

        $site = $item['site'];
        $issues = [];
        $issues = array_merge($issues, $this->titleIssues($site, $entry->title(), (string) $entry->get('seo.title'), $entry->url(), $this->entryEditUrl($entry), 'entry:'.$entry->id()));
        $issues = array_merge($issues, $this->descriptionIssues($site, (string) ($entry->get('seo.description') ?? $entry->get('excerpt') ?? ''), $entry->url(), $this->entryEditUrl($entry), 'entry:'.$entry->id()));

        $html = '';
        try {
            $html = $this->probe->renderEntry($entry);
        } catch (\Throwable) {
            $html = '';
        }

        $issues = array_merge($issues, $this->headingIssues($site, $html, $entry->url(), $this->entryEditUrl($entry), 'entry:'.$entry->id()));
        $issues = array_merge($issues, $this->brokenLinkIssues($site, $html, $entry->url(), $this->entryEditUrl($entry), 'entry:'.$entry->id()));
        $issues = array_merge($issues, $this->imageAltIssuesFromEntry($site, $entry));
        $issues = array_merge($issues, $this->noindexIssues($site, $entry));

        return $issues;
    }

    /**
     * @param  array{type: string, site: string, id: string, meta: array<string, mixed>}  $item
     * @return list<HealthIssue>
     */
    private function scanTerm(array $item): array
    {
        $taxonomy = (string) ($item['meta']['taxonomy'] ?? '');
        $slug = (string) ($item['meta']['slug'] ?? '');
        $term = $this->terms->find($taxonomy, $slug);
        if (! $term) {
            return [];
        }

        $site = $item['site'];
        $edit = route('crom.terms.edit', [$taxonomy, $slug]);
        $issues = [];
        $issues = array_merge($issues, $this->titleIssues($site, $term->title(), null, $term->url(), $edit, 'term:'.$taxonomy.'::'.$slug));
        $desc = (string) ($term->get('content') ?? $term->get('description') ?? '');
        $issues = array_merge($issues, $this->descriptionIssues($site, $desc, $term->url(), $edit, 'term:'.$taxonomy.'::'.$slug));

        try {
            $html = $this->probe->renderTerm($term);
        } catch (\Throwable) {
            $html = '';
        }
        $issues = array_merge($issues, $this->headingIssues($site, $html, $term->url(), $edit, 'term:'.$taxonomy.'::'.$slug));
        $issues = array_merge($issues, $this->brokenLinkIssues($site, $html, $term->url(), $edit, 'term:'.$taxonomy.'::'.$slug));

        return $issues;
    }

    /**
     * @param  array{type: string, site: string, id: string, meta: array<string, mixed>}  $item
     * @return list<HealthIssue>
     */
    private function scanResource(array $item): array
    {
        $handle = (string) ($item['meta']['resource'] ?? '');
        $key = $item['meta']['key'] ?? null;
        $resource = $this->resources->find($handle);
        $model = $resource && $key !== null ? $resource->find($key) : null;
        if (! $resource || ! $model) {
            return [];
        }

        $site = $item['site'];
        $title = $resource->titleOf($model);
        $url = $resource->url($model);
        $edit = route('crom.resources.edit', [$handle, $model->getKey()]);
        $ref = 'resource:'.$handle.':'.$model->getKey();
        $issues = $this->titleIssues($site, $title, null, $url, $edit, $ref);

        try {
            $html = $this->probe->renderResource($resource, $model);
        } catch (\Throwable) {
            $html = '';
        }
        $issues = array_merge($issues, $this->headingIssues($site, $html, $url, $edit, $ref));
        $issues = array_merge($issues, $this->brokenLinkIssues($site, $html, $url, $edit, $ref));

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function scanGlobalChecks(?string $siteFilter): array
    {
        $issues = [];
        $issues = array_merge($issues, $this->duplicateMetaIssues($siteFilter));
        $issues = array_merge($issues, $this->redirectChainIssues());
        $issues = array_merge($issues, $this->orphanIssues($siteFilter));
        $issues = array_merge($issues, $this->translationIssues($siteFilter));
        $issues = array_merge($issues, $this->largeImageIssues());

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function titleIssues(string $site, string $title, ?string $seoTitle, ?string $url, ?string $edit, string $ref): array
    {
        $value = trim((string) ($seoTitle ?: $title));
        $issues = [];
        if ($value === '') {
            $issues[] = new HealthIssue(HealthIssue::makeId('title_missing', $site, $ref), 'title', HealthIssue::SEVERITY_ERROR, $site, __('Missing title'), __('This page has no title.'), $url, $edit);
        } elseif (mb_strlen($value) < 15) {
            $issues[] = new HealthIssue(HealthIssue::makeId('title_short', $site, $ref), 'title', HealthIssue::SEVERITY_WARNING, $site, __('Title too short'), __('“:title” is under 15 characters.', ['title' => $value]), $url, $edit, ['length' => mb_strlen($value)]);
        } elseif (mb_strlen($value) > 60) {
            $issues[] = new HealthIssue(HealthIssue::makeId('title_long', $site, $ref), 'title', HealthIssue::SEVERITY_WARNING, $site, __('Title too long'), __('“:title” is over 60 characters.', ['title' => Str::limit($value, 40)]), $url, $edit, ['length' => mb_strlen($value)]);
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function descriptionIssues(string $site, string $description, ?string $url, ?string $edit, string $ref): array
    {
        $value = trim(strip_tags($description));
        $issues = [];
        if ($value === '') {
            $issues[] = new HealthIssue(HealthIssue::makeId('description_missing', $site, $ref), 'description', HealthIssue::SEVERITY_WARNING, $site, __('Missing description'), __('This page has no meta description.'), $url, $edit);
        } elseif (mb_strlen($value) < 50) {
            $issues[] = new HealthIssue(HealthIssue::makeId('description_short', $site, $ref), 'description', HealthIssue::SEVERITY_INFO, $site, __('Description too short'), __('Description is under 50 characters.'), $url, $edit, ['length' => mb_strlen($value)]);
        } elseif (mb_strlen($value) > 160) {
            $issues[] = new HealthIssue(HealthIssue::makeId('description_long', $site, $ref), 'description', HealthIssue::SEVERITY_WARNING, $site, __('Description too long'), __('Description is over 160 characters.'), $url, $edit, ['length' => mb_strlen($value)]);
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function headingIssues(string $site, string $html, ?string $url, ?string $edit, string $ref): array
    {
        if ($html === '') {
            return [];
        }
        preg_match_all('/<h1\b[^>]*>/i', $html, $m);
        $count = count($m[0] ?? []);
        if ($count === 0) {
            return [new HealthIssue(HealthIssue::makeId('h1_missing', $site, $ref), 'headings', HealthIssue::SEVERITY_WARNING, $site, __('Missing H1'), __('Rendered HTML has no H1.'), $url, $edit)];
        }
        if ($count > 1) {
            return [new HealthIssue(HealthIssue::makeId('h1_multiple', $site, $ref), 'headings', HealthIssue::SEVERITY_WARNING, $site, __('Multiple H1s'), __('Rendered HTML has :count H1 headings.', ['count' => $count]), $url, $edit, ['count' => $count])];
        }

        return [];
    }

    /**
     * @return list<HealthIssue>
     */
    private function brokenLinkIssues(string $site, string $html, ?string $url, ?string $edit, string $ref): array
    {
        if ($html === '') {
            return [];
        }

        preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\']/i', $html, $m);
        $issues = [];
        $known = $this->knownUris($site);

        foreach (array_unique($m[1] ?? []) as $href) {
            $path = $this->internalPath($href);
            if ($path === null) {
                continue;
            }
            if (isset($known[$path])) {
                continue;
            }
            if ($this->redirects->find($path)) {
                continue;
            }
            $issues[] = new HealthIssue(
                HealthIssue::makeId('broken_link', $site, $ref, $path),
                'broken_links',
                HealthIssue::SEVERITY_ERROR,
                $site,
                __('Broken internal link'),
                __('Link to :path is not a known URI or redirect.', ['path' => $path]),
                $url,
                $edit,
                ['href' => $path],
            );
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function imageAltIssuesFromEntry(string $site, Entry $entry): array
    {
        $issues = [];
        foreach ($entry->blueprint()->fields() as $field) {
            if ($field->type() !== 'assets') {
                continue;
            }
            foreach ((array) $entry->get($field->handle()) as $path) {
                $asset = is_string($path) ? $this->assets->find($path) : null;
                if (! $asset?->isImage()) {
                    continue;
                }
                if (trim((string) $asset->alt()) !== '') {
                    continue;
                }
                $issues[] = new HealthIssue(
                    HealthIssue::makeId('image_alt', $site, 'entry:'.$entry->id(), $asset->path()),
                    'image_alt',
                    HealthIssue::SEVERITY_WARNING,
                    $site,
                    __('Image without alt'),
                    __('Asset :path has no alt text.', ['path' => $asset->path()]),
                    $entry->url(),
                    $this->entryEditUrl($entry),
                    ['path' => $asset->path()],
                );
            }
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function noindexIssues(string $site, Entry $entry): array
    {
        if (! $entry->get('seo.noindex')) {
            return [];
        }

        $issues = [];
        $url = $entry->url();
        foreach ($this->menus->all() as $menu) {
            if ($this->menuContainsUrl($menu->tree(), $url)) {
                $issues[] = new HealthIssue(
                    HealthIssue::makeId('noindex_nav', $site, 'entry:'.$entry->id(), $menu->handle()),
                    'noindex',
                    HealthIssue::SEVERITY_WARNING,
                    $site,
                    __('Noindex page in navigation'),
                    __('“:title” is noindexed but linked from :menu.', ['title' => $entry->title(), 'menu' => $menu->handle()]),
                    $url,
                    $this->entryEditUrl($entry),
                );
            }
        }

        $canonical = (string) ($entry->get('seo.canonical') ?? '');
        if ($canonical !== '') {
            $path = $this->internalPath($canonical);
            if ($path !== null) {
                $target = $this->entries->findByUri($path, $site);
                if (! $target) {
                    $issues[] = new HealthIssue(
                        HealthIssue::makeId('canonical_missing', $site, 'entry:'.$entry->id()),
                        'noindex',
                        HealthIssue::SEVERITY_ERROR,
                        $site,
                        __('Canonical points to missing page'),
                        __('Canonical :path does not resolve.', ['path' => $path]),
                        $url,
                        $this->entryEditUrl($entry),
                    );
                } elseif ($target->get('seo.noindex')) {
                    $issues[] = new HealthIssue(
                        HealthIssue::makeId('canonical_noindex', $site, 'entry:'.$entry->id()),
                        'noindex',
                        HealthIssue::SEVERITY_WARNING,
                        $site,
                        __('Canonical points to noindexed page'),
                        __('Canonical targets a noindexed entry.'),
                        $url,
                        $this->entryEditUrl($entry),
                    );
                }
            }
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function duplicateMetaIssues(?string $siteFilter): array
    {
        $titles = [];
        $descriptions = [];
        $issues = [];

        $query = $this->entries->query()->where('status', Entry::PUBLISHED);
        foreach ($query->get() as $entry) {
            if (! $entry instanceof Entry) {
                continue;
            }
            $site = $entry->site() ?: $this->sites->default()->handle();
            if ($siteFilter && $site !== $siteFilter) {
                continue;
            }
            $title = trim((string) ($entry->get('seo.title') ?: $entry->title()));
            $desc = trim((string) ($entry->get('seo.description') ?? ''));
            if ($title !== '') {
                $titles[$site][mb_strtolower($title)][] = $entry;
            }
            if ($desc !== '') {
                $descriptions[$site][mb_strtolower($desc)][] = $entry;
            }
        }

        foreach ($titles as $site => $map) {
            foreach ($map as $value => $entries) {
                if (count($entries) < 2) {
                    continue;
                }
                foreach ($entries as $entry) {
                    $issues[] = new HealthIssue(
                        HealthIssue::makeId('title_duplicate', $site, 'entry:'.$entry->id(), $value),
                        'title',
                        HealthIssue::SEVERITY_WARNING,
                        $site,
                        __('Duplicate title'),
                        __('Title is shared with other pages.'),
                        $entry->url(),
                        $this->entryEditUrl($entry),
                    );
                }
            }
        }

        foreach ($descriptions as $site => $map) {
            foreach ($map as $value => $entries) {
                if (count($entries) < 2) {
                    continue;
                }
                foreach ($entries as $entry) {
                    $issues[] = new HealthIssue(
                        HealthIssue::makeId('description_duplicate', $site, 'entry:'.$entry->id(), $value),
                        'description',
                        HealthIssue::SEVERITY_WARNING,
                        $site,
                        __('Duplicate description'),
                        __('Meta description is shared with other pages.'),
                        $entry->url(),
                        $this->entryEditUrl($entry),
                    );
                }
            }
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function redirectChainIssues(): array
    {
        $issues = [];
        foreach ($this->redirects->all() as $redirect) {
            if (! $redirect->enabled) {
                continue;
            }
            $seen = [$redirect->from];
            $to = $redirect->to;
            $hops = 0;
            while ($hops < 10) {
                $path = $this->internalPath($to) ?? (str_starts_with($to, '/') ? $to : null);
                if ($path === null) {
                    break;
                }
                if (in_array($path, $seen, true)) {
                    $issues[] = new HealthIssue(
                        HealthIssue::makeId('redirect_loop', 'default', $redirect->from),
                        'redirects',
                        HealthIssue::SEVERITY_ERROR,
                        'default',
                        __('Redirect loop'),
                        __('Redirect from :from loops.', ['from' => $redirect->from]),
                        $redirect->from,
                        route('crom.redirects.index'),
                    );
                    break;
                }
                $next = $this->redirects->find($path);
                if (! $next) {
                    if ($hops >= 1) {
                        $issues[] = new HealthIssue(
                            HealthIssue::makeId('redirect_chain', 'default', $redirect->from),
                            'redirects',
                            HealthIssue::SEVERITY_WARNING,
                            'default',
                            __('Redirect chain'),
                            __('Redirect from :from chains through :hops hops.', ['from' => $redirect->from, 'hops' => $hops + 1]),
                            $redirect->from,
                            route('crom.redirects.index'),
                            ['hops' => $hops + 1],
                        );
                    }
                    break;
                }
                $seen[] = $path;
                $to = $next->to;
                $hops++;
            }
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function orphanIssues(?string $siteFilter): array
    {
        $linked = [];
        foreach ($this->menus->all() as $menu) {
            $this->collectMenuUrls($menu->tree(), $linked);
        }

        foreach ($this->entries->query()->where('status', Entry::PUBLISHED)->get() as $entry) {
            if (! $entry instanceof Entry) {
                continue;
            }
            try {
                $html = $this->probe->renderEntry($entry);
            } catch (\Throwable) {
                continue;
            }
            preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\']/i', $html, $m);
            foreach ($m[1] ?? [] as $href) {
                $path = $this->internalPath($href);
                if ($path) {
                    $linked[$path] = true;
                }
            }
        }

        $issues = [];
        foreach ($this->entries->query()->where('status', Entry::PUBLISHED)->get() as $entry) {
            if (! $entry instanceof Entry || ! $entry->url()) {
                continue;
            }
            $site = $entry->site() ?: $this->sites->default()->handle();
            if ($siteFilter && $site !== $siteFilter) {
                continue;
            }
            if ($entry->url() === '/') {
                continue;
            }
            if (isset($linked[$entry->url()])) {
                continue;
            }
            $issues[] = new HealthIssue(
                HealthIssue::makeId('orphan', $site, 'entry:'.$entry->id()),
                'orphans',
                HealthIssue::SEVERITY_INFO,
                $site,
                __('Orphan page'),
                __('“:title” is not linked from navigation or other pages.', ['title' => $entry->title()]),
                $entry->url(),
                $this->entryEditUrl($entry),
            );
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function translationIssues(?string $siteFilter): array
    {
        if (! $this->sites->enabled() || count($this->sites->all()) < 2) {
            return [];
        }

        $issues = [];
        foreach ($this->entries->query()->where('status', Entry::PUBLISHED)->get() as $entry) {
            if (! $entry instanceof Entry || $entry->isLocalization()) {
                continue;
            }
            $site = $entry->site() ?: $this->sites->default()->handle();
            if ($siteFilter && $site !== $siteFilter) {
                continue;
            }
            foreach ($this->sites->all() as $other) {
                if ($other->handle() === $site) {
                    continue;
                }
                if ($entry->localization($other->handle())) {
                    continue;
                }
                $issues[] = new HealthIssue(
                    HealthIssue::makeId('translation_missing', $site, 'entry:'.$entry->id(), $other->handle()),
                    'translations',
                    HealthIssue::SEVERITY_INFO,
                    $site,
                    __('Missing translation'),
                    __('“:title” has no :lang localization.', ['title' => $entry->title(), 'lang' => $other->name()]),
                    $entry->url(),
                    $this->entryEditUrl($entry),
                    ['missing_site' => $other->handle()],
                );
            }
        }

        return $issues;
    }

    /**
     * @return list<HealthIssue>
     */
    private function largeImageIssues(): array
    {
        $threshold = (int) config('crom.seo.health.large_image_bytes', 500_000);
        $issues = [];
        foreach ($this->assets->in('') as $asset) {
            if (! $asset->isImage()) {
                continue;
            }
            $size = (int) ($asset->get('size') ?? 0);
            if ($size < $threshold) {
                continue;
            }
            $issues[] = new HealthIssue(
                HealthIssue::makeId('large_image', 'default', $asset->path()),
                'large_images',
                HealthIssue::SEVERITY_WARNING,
                'default',
                __('Oversized image'),
                __(':path is :kb KB (threshold :limit KB).', [
                    'path' => $asset->path(),
                    'kb' => (int) round($size / 1024),
                    'limit' => (int) round($threshold / 1024),
                ]),
                $asset->url(),
                route('crom.assets.index'),
                ['path' => $asset->path(), 'size' => $size],
            );
        }

        // Also walk nested folders shallowly
        foreach ($this->assets->folders('') as $folder) {
            foreach ($this->assets->in($folder) as $asset) {
                if (! $asset->isImage()) {
                    continue;
                }
                $size = (int) ($asset->get('size') ?? 0);
                if ($size < $threshold) {
                    continue;
                }
                $issues[] = new HealthIssue(
                    HealthIssue::makeId('large_image', 'default', $asset->path()),
                    'large_images',
                    HealthIssue::SEVERITY_WARNING,
                    'default',
                    __('Oversized image'),
                    __(':path is :kb KB (threshold :limit KB).', [
                        'path' => $asset->path(),
                        'kb' => (int) round($size / 1024),
                        'limit' => (int) round($threshold / 1024),
                    ]),
                    $asset->url(),
                    route('crom.assets.index'),
                    ['path' => $asset->path(), 'size' => $size],
                );
            }
        }

        return $issues;
    }

    /**
     * @return array<string, true>
     */
    private function knownUris(string $site): array
    {
        $known = ['/' => true];
        foreach ($this->entries->query()->where('site', $site)->get() as $entry) {
            if ($entry instanceof Entry && $entry->url()) {
                $known[$entry->url()] = true;
            }
        }
        foreach ($this->taxonomies->all() as $taxonomy) {
            if (! $taxonomy->route()) {
                continue;
            }
            foreach ($this->terms->all($taxonomy->handle()) as $term) {
                if ($term->url()) {
                    $known[$term->url()] = true;
                }
            }
        }
        foreach ($this->resources->all() as $resource) {
            if (! $resource->route()) {
                continue;
            }
            foreach ($resource->query()->limit(500)->get() as $model) {
                $uri = $resource->uri($model);
                if ($uri) {
                    $known[$uri] = true;
                }
            }
        }

        return $known;
    }

    private function internalPath(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:') || str_starts_with($href, 'javascript:')) {
            return null;
        }
        if (str_starts_with($href, '//') || preg_match('#^https?://#i', $href)) {
            $host = parse_url($href, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            if ($host && $appHost && strcasecmp((string) $host, (string) $appHost) !== 0) {
                return null;
            }
            $path = parse_url($href, PHP_URL_PATH) ?: '/';
        } else {
            $path = explode('?', $href, 2)[0];
        }
        $path = '/'.trim($path, '/');

        return $path === '//' ? null : ($path === '' ? '/' : $path);
    }

    private function entryEditUrl(Entry $entry): string
    {
        return route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]);
    }

    /**
     * @param  array<int, mixed>  $tree
     * @param  array<string, true>  $linked
     */
    private function collectMenuUrls(array $tree, array &$linked): void
    {
        foreach ($tree as $node) {
            if (! is_array($node)) {
                continue;
            }
            $url = $node['url'] ?? $node['uri'] ?? null;
            if (is_string($url) && ($path = $this->internalPath($url))) {
                $linked[$path] = true;
            }
            if (isset($node['children']) && is_array($node['children'])) {
                $this->collectMenuUrls($node['children'], $linked);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $tree
     */
    private function menuContainsUrl(array $tree, ?string $url): bool
    {
        if (! $url) {
            return false;
        }
        $linked = [];
        $this->collectMenuUrls($tree, $linked);

        return isset($linked[$url]);
    }
}
