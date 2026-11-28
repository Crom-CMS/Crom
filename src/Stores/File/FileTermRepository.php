<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Term;
use Crom\Contracts\TermRepository;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Sites\Sites;
use Crom\Support\Files;
use Crom\Support\FrontMatter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

/**
 * Terms: content/taxonomies/{taxonomy}/{slug}.md, or
 * content/taxonomies/{taxonomy}/{site}/{slug}.md when multi-site is on.
 */
class FileTermRepository implements TermRepository
{
    /** @var array<string, Collection<string, Term>> */
    private array $cache = [];

    public function __construct(private readonly string $contentPath) {}

    public function all(string $taxonomy): Collection
    {
        return ($this->cache[$taxonomy] ??= $this->load($taxonomy))->map(fn (Term $term) => clone $term);
    }

    public function find(string $taxonomy, string $slug): ?Term
    {
        return $this->all($taxonomy)->get($slug);
    }

    public function findMany(string $taxonomy, array $slugs): Collection
    {
        $terms = $this->all($taxonomy);

        return (new Collection($slugs))
            ->filter(fn ($slug) => is_string($slug) && $terms->has($slug))
            ->unique()
            ->map(fn (string $slug) => $terms->get($slug))
            ->values();
    }

    public function save(Term $term): Term
    {
        $path = $this->path($term->taxonomyHandle(), $term->slug(), $term->site());
        $original = $term->originalSlug();

        if ($original !== null && is_file($path)) {
            throw new InvalidArgumentException(__('Another term already uses the slug :slug.', ['slug' => $term->slug()]));
        }

        $data = $term->data();
        $body = (string) ($data['content'] ?? '');
        unset($data['content'], $data['site'], $data['origin']);

        if (app(Sites::class)->enabled() || $term->site() !== 'default') {
            $data = ['site' => $term->site()] + $data;
        }

        if ($term->originId()) {
            $data['origin'] = $term->originId();
        }

        Files::atomicWrite($path, FrontMatter::compose($data, $body));

        if ($original !== null) {
            Files::delete($this->path($term->taxonomyHandle(), $original, $term->site()));
        }

        $term->setUpdatedAt(Carbon::now())->markPersisted();
        unset($this->cache[$term->taxonomyHandle()]);
        Event::dispatch(new TermSaved($term));

        return $term;
    }

    public function delete(Term $term): void
    {
        Files::delete($this->path($term->taxonomyHandle(), $term->originalSlug() ?? $term->slug(), $term->site()));
        unset($this->cache[$term->taxonomyHandle()]);
        Event::dispatch(new TermDeleted($term));
    }

    public function deleteTaxonomy(string $taxonomy): void
    {
        foreach (glob($this->directory($taxonomy, null).'/*.md') ?: [] as $file) {
            Files::delete($file);
        }

        foreach (glob($this->directory($taxonomy, null).'/*/*.md') ?: [] as $file) {
            Files::delete($file);
        }

        @rmdir($this->directory($taxonomy, null));
        unset($this->cache[$taxonomy]);
    }

    /**
     * @return Collection<string, Term>
     */
    private function load(string $taxonomy): Collection
    {
        $sites = app(Sites::class);
        $current = $sites->current()->handle();
        $default = $sites->default()->handle();
        $bySlug = [];

        $ingest = function (string $file, ?string $siteFromPath) use (&$bySlug, $taxonomy): void {
            [$data, $body] = FrontMatter::parse((string) file_get_contents($file));
            $data = (array) $data;

            if (! array_key_exists('content', $data) && trim($body) !== '') {
                $data['content'] = rtrim($body);
            }

            $site = (string) ($data['site'] ?? $siteFromPath ?? 'default');
            unset($data['site']);
            $origin = isset($data['origin']) ? (string) $data['origin'] : null;
            unset($data['origin']);

            $term = Term::make($taxonomy, basename($file, '.md'), $data)
                ->setSite($site)
                ->setOrigin($origin)
                ->setUpdatedAt(Carbon::createFromTimestamp((int) filemtime($file)));

            $bySlug[$term->slug()][$site] = $term;
        };

        foreach (glob($this->directory($taxonomy, null).'/*.md') ?: [] as $file) {
            $ingest($file, null);
        }

        if ($sites->usesSiteFolders()) {
            foreach (glob($this->directory($taxonomy, null).'/*/*.md') ?: [] as $file) {
                $site = basename(dirname($file));
                $ingest($file, $site);
            }
        }

        $terms = new Collection;

        foreach ($bySlug as $slug => $versions) {
            $term = $versions[$current] ?? $versions[$default] ?? reset($versions);
            $terms->put($slug, $term);
        }

        return $terms->sortBy(fn (Term $term) => mb_strtolower($term->title()));
    }

    private function directory(string $taxonomy, ?string $site): string
    {
        $base = $this->contentPath.'/taxonomies/'.Files::safeHandle($taxonomy);

        return $site ? $base.'/'.Files::safeHandle($site) : $base;
    }

    private function path(string $taxonomy, string $slug, string $site = 'default'): string
    {
        $sites = app(Sites::class);
        $dir = $sites->usesSiteFolders()
            ? $this->directory($taxonomy, $site)
            : $this->directory($taxonomy, null);

        return $dir.'/'.Files::safeHandle($slug).'.md';
    }
}
