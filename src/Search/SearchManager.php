<?php

declare(strict_types=1);

namespace Crom\Search;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\SearchDriver;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Search\Drivers\AlgoliaDriver;
use Crom\Search\Drivers\DatabaseDriver;
use Crom\Search\Drivers\LocalDriver;
use Crom\Search\Drivers\MeilisearchDriver;
use Crom\Sites\Sites;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Resolves search indexes, updates documents, and runs queries.
 */
class SearchManager
{
    /** @var array<string, SearchDriver> */
    private array $drivers = [];

    public function __construct(
        private readonly DocumentFactory $documents,
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly Sites $sites,
        private readonly ConnectionInterface $connection,
        private readonly ?ResourceManager $resources = null,
    ) {}

    private function resources(): ResourceManager
    {
        return $this->resources ?? app(ResourceManager::class);
    }

    public function enabled(): bool
    {
        return $this->indexes() !== [];
    }

    public function defaultIndex(): ?string
    {
        $default = (string) config('crom.search.default', 'site');

        return isset($this->indexes()[$default]) ? $default : array_key_first($this->indexes());
    }

    /**
     * @return array<string, array{driver: string, searchables: list<string>, fields: array<string, int>, filter: ?string}>
     */
    public function indexes(): array
    {
        return (array) config('crom.search.indexes', []);
    }

    public function query(string $index): SearchQuery
    {
        return new SearchQuery($this, $index);
    }

    /**
     * @return Collection<int, SearchResult>
     */
    public function search(string $index, string $query, ?string $site = null, int $limit = 100): Collection
    {
        $config = $this->indexes()[$index] ?? null;

        if ($config === null || trim($query) === '') {
            return collect();
        }

        $site ??= $this->sites->current()->handle();
        $fields = (array) ($config['fields'] ?? ['title' => 10, 'content' => 1]);

        if ($site === '*') {
            $merged = collect();

            foreach ($this->sites->all() as $siteObj) {
                $merged = $merged->merge(
                    $this->driver($index)->search($index, $siteObj->handle(), $query, $fields, $limit)
                );
            }

            return $merged->sortByDesc(fn (SearchResult $r) => $r->score)->take($limit)->values();
        }

        return $this->driver($index)->search($index, $site, $query, $fields, $limit);
    }

    public function updateEntry(Entry $entry): void
    {
        foreach ($this->indexes() as $name => $config) {
            if (! $this->indexesEntry($entry, $config)) {
                $this->driver($name)->delete($name, $entry->site(), 'entry:'.$entry->id());

                continue;
            }

            $doc = $this->documents->fromEntry($entry, (array) ($config['fields'] ?? []));

            $weights = (array) ($config['fields'] ?? []);
            if ($doc) {
                $this->driver($name)->upsert($name, $doc, $weights);
            } else {
                $this->driver($name)->delete($name, $entry->site(), 'entry:'.(string) $entry->id());
            }
        }
    }

    public function deleteEntry(Entry $entry): void
    {
        foreach (array_keys($this->indexes()) as $name) {
            $this->driver($name)->delete($name, $entry->site(), 'entry:'.(string) $entry->id());
        }
    }

    public function updateTerm(Term $term): void
    {
        foreach ($this->indexes() as $name => $config) {
            if (! $this->indexesTerm($term, $config)) {
                $this->driver($name)->delete($name, $term->site(), 'term:'.$term->taxonomyHandle().'::'.$term->slug());

                continue;
            }

            $doc = $this->documents->fromTerm($term, (array) ($config['fields'] ?? []));

            if ($doc) {
                $this->driver($name)->upsert($name, $doc, (array) ($config['fields'] ?? []));
            }
        }
    }

    public function deleteTerm(Term $term): void
    {
        foreach (array_keys($this->indexes()) as $name) {
            $this->driver($name)->delete($name, $term->site(), 'term:'.$term->taxonomyHandle().'::'.$term->slug());
        }
    }

    public function updateResource(Resource $resource, Model $model): void
    {
        foreach ($this->indexes() as $name => $config) {
            if (! $this->indexesResource($resource, $config)) {
                $this->deleteResource($resource, $model);

                continue;
            }

            $fields = $this->resourceFields($resource, $config);
            $doc = $this->documents->fromResource($resource, $model, $fields);

            if ($doc) {
                $this->driver($name)->upsert($name, $doc, $fields);
            } else {
                $this->deleteResource($resource, $model);
            }
        }
    }

    public function deleteResource(Resource $resource, Model $model): void
    {
        $site = (string) (data_get($model, 'site') ?: $this->sites->default()->handle());
        $id = 'resource:'.$resource->handle().':'.$model->getKey();

        foreach (array_keys($this->indexes()) as $name) {
            $this->driver($name)->delete($name, $site, $id);
        }
    }

    /**
     * Rebuild one or all indexes. Returns the number of documents written.
     */
    public function rebuild(?string $index = null): int
    {
        $names = $index ? [$index] : array_keys($this->indexes());
        $count = 0;

        foreach ($names as $name) {
            $config = $this->indexes()[$name] ?? null;

            if ($config === null) {
                continue;
            }

            $this->driver($name)->clear($name);

            foreach ((array) ($config['searchables'] ?? []) as $searchable) {
                if (str_starts_with($searchable, 'collection:')) {
                    $handle = substr($searchable, strlen('collection:'));
                    if (! $this->collections->find($handle)) {
                        continue;
                    }

                    foreach ($this->entries->query()->whereCollection($handle)->whereSite('*')->get() as $entry) {
                        $doc = $this->documents->fromEntry($entry, (array) ($config['fields'] ?? []));
                        $weights = (array) ($config['fields'] ?? []);
                        if ($doc) {
                            $this->driver($name)->upsert($name, $doc, $weights);
                            $count++;
                        }
                    }
                }

                if (str_starts_with($searchable, 'taxonomy:')) {
                    $handle = substr($searchable, strlen('taxonomy:'));
                    if (! $this->taxonomies->find($handle)) {
                        continue;
                    }

                    $weights = (array) ($config['fields'] ?? []);
                    foreach ($this->terms->all($handle) as $term) {
                        $doc = $this->documents->fromTerm($term, $weights);
                        if ($doc) {
                            $this->driver($name)->upsert($name, $doc, $weights);
                            $count++;
                        }
                    }
                }

                if (str_starts_with($searchable, 'resource:')) {
                    $handle = substr($searchable, strlen('resource:'));
                    $resource = $this->resources()->find($handle);
                    if (! $resource) {
                        continue;
                    }

                    $fields = $this->resourceFields($resource, $config);
                    foreach ($resource->query()->get() as $model) {
                        $doc = $this->documents->fromResource($resource, $model, $fields);
                        if ($doc) {
                            $this->driver($name)->upsert($name, $doc, $fields);
                            $count++;
                        }
                    }
                }
            }
        }

        return $count;
    }

    public function driver(string $index): SearchDriver
    {
        if (isset($this->drivers[$index])) {
            return $this->drivers[$index];
        }

        $config = $this->indexes()[$index] ?? [];
        $name = (string) ($config['driver'] ?? 'local');

        if ($factory = app(\Crom\Addon\AddonManager::class)->searchDriver($name)) {
            return $this->drivers[$index] = $factory($config, $this->connection);
        }

        return $this->drivers[$index] = match ($name) {
            'database' => new DatabaseDriver($this->connection),
            'algolia' => new AlgoliaDriver(
                (string) config('crom.search.algolia.app_id', env('ALGOLIA_APP_ID', '')),
                (string) config('crom.search.algolia.api_key', env('ALGOLIA_SECRET', env('ALGOLIA_API_KEY', ''))),
            ),
            'meilisearch' => new MeilisearchDriver(
                (string) config('crom.search.meilisearch.host', env('MEILISEARCH_HOST', 'http://127.0.0.1:7700')),
                (string) config('crom.search.meilisearch.key', env('MEILISEARCH_KEY', '')),
            ),
            default => new LocalDriver((string) (config('crom.paths.search') ?: storage_path('crom/search'))),
        };
    }

    private function indexesEntry(Entry $entry, array $config): bool
    {
        $needle = 'collection:'.$entry->collectionHandle();

        return in_array($needle, (array) ($config['searchables'] ?? []), true)
            || in_array('collection:*', (array) ($config['searchables'] ?? []), true);
    }

    private function indexesTerm(Term $term, array $config): bool
    {
        $needle = 'taxonomy:'.$term->taxonomyHandle();

        return in_array($needle, (array) ($config['searchables'] ?? []), true);
    }

    private function indexesResource(Resource $resource, array $config): bool
    {
        $needle = 'resource:'.$resource->handle();

        return in_array($needle, (array) ($config['searchables'] ?? []), true)
            || in_array('resource:*', (array) ($config['searchables'] ?? []), true);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, int>
     */
    private function resourceFields(Resource $resource, array $config): array
    {
        $configured = (array) ($config['fields'] ?? []);

        if ($configured === []) {
            $configured = ['title' => 10];
            foreach ($resource->searchFields() as $field) {
                $configured[$field] = $field === $resource->titleField() ? 10 : 1;
            }
        }

        $safe = [];
        foreach ($configured as $handle => $weight) {
            $handle = (string) $handle;
            if ($handle === 'title' || $resource->isExposable($handle)) {
                $safe[$handle] = (int) $weight;
            }
        }

        return $safe !== [] ? $safe : ['title' => 10];
    }
}
