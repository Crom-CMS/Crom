<?php

declare(strict_types=1);

namespace Crom\Seo;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Resources\ResourceManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as LaravelCollection;

/**
 * Builds sitemap.xml. A single URL set while every collection (and taxonomy) fits in one file;
 * otherwise a sitemap index pointing at /sitemaps/{collection}/{page}.xml
 * (/sitemaps/taxonomy-{handle}/{page}.xml for term pages).
 */
class Sitemap
{
    public const PER_FILE = 1000;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly EntryRepository $entries,
        private readonly TaxonomyRepository $taxonomies,
        private readonly ?ResourceManager $resources = null,
    ) {}

    public function perFile(): int
    {
        return max(1, (int) config('crom.seo.sitemap_per_file', self::PER_FILE));
    }

    /**
     * @return LaravelCollection<string, LaravelCollection<int, Entry>> entries by collection handle
     */
    public function entriesByCollection(): LaravelCollection
    {
        return $this->collections->all()
            ->filter(fn ($collection) => $collection->routable() && $collection->get('sitemap', true) !== false)
            ->mapWithKeys(fn ($collection) => [$collection->handle() => $this->entriesFor($collection->handle())])
            ->filter(fn (LaravelCollection $entries) => $entries->isNotEmpty());
    }

    /**
     * Pages of the sitemap: entries by collection handle, then terms by "taxonomy-{handle}".
     *
     * @return LaravelCollection<string, LaravelCollection<int, Entry|Term>>
     */
    public function groups(): LaravelCollection
    {
        $groups = $this->entriesByCollection();

        foreach ($this->taxonomies->all() as $taxonomy) {
            if (! $taxonomy->routable() || $taxonomy->get('sitemap', true) === false) {
                continue;
            }

            $counts = $taxonomy->termCounts();
            $terms = $taxonomy->terms()
                ->filter(fn (Term $term) => ($counts[$term->slug()] ?? 0) > 0)
                ->sortBy(fn (Term $term) => $term->url())
                ->values();

            if ($terms->isNotEmpty()) {
                $groups->put('taxonomy-'.$taxonomy->handle(), $terms);
            }
        }

        $manager = $this->resources ?? app(ResourceManager::class);
        foreach ($manager->all() as $resource) {
            if (! $resource->sitemap()) {
                continue;
            }

            $items = $resource->query()->get()
                ->map(function ($model) use ($resource) {
                    $url = $resource->url($model);
                    if (! $url) {
                        return null;
                    }

                    $updated = data_get($model, 'updated_at');

                    return new SitemapUrl(
                        $url,
                        $updated ? Carbon::parse($updated) : null,
                    );
                })
                ->filter()
                ->sortBy(fn (SitemapUrl $row) => $row->url())
                ->values();

            if ($items->isNotEmpty()) {
                $groups->put('resource-'.$resource->handle(), $items);
            }
        }

        return $groups;
    }

    /**
     * @return LaravelCollection<int, Entry>
     */
    public function entriesFor(string $collection): LaravelCollection
    {
        $query = $this->entries->query()
            ->whereCollection($collection)
            ->where('status', Entry::PUBLISHED);

        if (app(\Crom\Sites\Sites::class)->enabled()) {
            $query->whereSite('*');
        }

        return $query
            ->get()
            ->filter(fn (Entry $entry) => $this->includes($entry))
            ->sortBy(fn (Entry $entry) => $entry->url())
            ->values();
    }

    public function includes(Entry $entry): bool
    {
        return $entry->published()
            && $entry->url() !== null
            && ! $entry->get('seo.noindex')
            && ! $entry->get('seo.sitemap_exclude')
            && ! $this->redirectsElsewhere($entry);
    }

    public function needsIndex(?LaravelCollection $groups = null): bool
    {
        $groups ??= $this->groups();

        return $groups->contains(fn (LaravelCollection $entries) => $entries->count() > $this->perFile());
    }

    public function index(): string
    {
        $groups = $this->groups();

        if (! $this->needsIndex($groups)) {
            return $this->urlSet($groups->flatten(1));
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($groups as $handle => $entries) {
            foreach ($entries->chunk($this->perFile())->values() as $i => $chunk) {
                $lastmod = $chunk->map(fn (Entry|Term|SitemapUrl $item) => $item->updatedAt())->filter()->max();

                $xml[] = '  <sitemap>';
                $xml[] = '    <loc>'.$this->xml($this->absolute('/sitemaps/'.$handle.'/'.($i + 1).'.xml')).'</loc>';

                if ($lastmod) {
                    $xml[] = '    <lastmod>'.$lastmod->toAtomString().'</lastmod>';
                }

                $xml[] = '  </sitemap>';
            }
        }

        $xml[] = '</sitemapindex>';

        return implode("\n", $xml)."\n";
    }

    /**
     * One page of a collection's sitemap, or null when it doesn't exist.
     */
    public function page(string $collection, int $page): ?string
    {
        $groups = $this->groups();

        if (! $groups->has($collection) || $page < 1) {
            return null;
        }

        $chunk = $groups[$collection]->slice(($page - 1) * $this->perFile(), $this->perFile());

        return $chunk->isEmpty() ? null : $this->urlSet($chunk);
    }

    /**
     * @param  LaravelCollection<int, Entry|Term>  $entries
     */
    public function urlSet(LaravelCollection $entries): string
    {
        $hreflang = app(\Crom\Sites\Sites::class)->enabled() && config('crom.seo.sitemap_hreflang', true);
        $xmlns = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';

        if ($hreflang) {
            $xmlns .= ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset '.$xmlns.'>'];

        foreach ($entries as $entry) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>'.$this->xml((string) $entry->absoluteUrl()).'</loc>';

            if ($entry instanceof Term || $entry instanceof SitemapUrl) {
                if ($lastmod = $entry->updatedAt()) {
                    $xml[] = '    <lastmod>'.$lastmod->toAtomString().'</lastmod>';
                }

                $xml[] = '  </url>';

                continue;
            }

            if ($lastmod = $entry->updatedAt() ?? $entry->date()) {
                $xml[] = '    <lastmod>'.$lastmod->toAtomString().'</lastmod>';
            }

            if (is_string($changefreq = $entry->get('seo.changefreq')) && $changefreq !== '') {
                $xml[] = '    <changefreq>'.$this->xml($changefreq).'</changefreq>';
            }

            if (is_numeric($priority = $entry->get('seo.priority'))) {
                $xml[] = '    <priority>'.number_format(min(1, max(0, (float) $priority)), 1).'</priority>';
            }

            if ($hreflang) {
                foreach (app(\Crom\Sites\Sites::class)->all() as $site) {
                    $localization = $entry->localization($site->handle());

                    if ($localization?->published() && $localization->absoluteUrl()) {
                        $xml[] = '    <xhtml:link rel="alternate" hreflang="'.$this->xml($site->lang()).'" href="'.$this->xml($localization->absoluteUrl()).'"/>';
                    }
                }
            }

            $xml[] = '  </url>';
        }

        $xml[] = '</urlset>';

        return implode("\n", $xml)."\n";
    }

    private function redirectsElsewhere(Entry $entry): bool
    {
        $canonical = $entry->get('seo.canonical');

        return is_string($canonical) && $canonical !== '' && rtrim($canonical, '/') !== rtrim((string) $entry->absoluteUrl(), '/');
    }

    private function absolute(string $path): string
    {
        return rtrim((string) (config('crom.site.url') ?: url('/')), '/').$path;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
