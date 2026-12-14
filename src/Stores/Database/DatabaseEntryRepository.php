<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryQuery;
use Crom\Routing\UriBuilder;
use Crom\Stores\AbstractEntryRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Entries stored in the crom_entries table. Rows are cached per request so
 * relationship lookups after eager loading do not hit the database again.
 */
class DatabaseEntryRepository extends AbstractEntryRepository
{
    public const TABLE = 'crom_entries';

    /** @var array<string, object|null> */
    private array $rows = [];

    public function __construct(
        CollectionRepository $collections,
        UriBuilder $uris,
        Dispatcher $events,
        private readonly ConnectionInterface $connection,
    ) {
        parent::__construct($collections, $uris, $events);
    }

    public function table(): Builder
    {
        return $this->connection->table(self::TABLE);
    }

    public function find(string $id): ?Entry
    {
        if (! array_key_exists($id, $this->rows)) {
            $this->rows[$id] = $this->table()->where('id', $id)->first();
        }

        return $this->rows[$id] ? $this->hydrate($this->rows[$id]) : null;
    }

    public function findMany(array $ids): Collection
    {
        $missing = array_values(array_filter($ids, fn ($id) => ! array_key_exists($id, $this->rows)));

        if ($missing !== []) {
            foreach ($missing as $id) {
                $this->rows[$id] = null;
            }

            foreach ($this->table()->whereIn('id', $missing)->get() as $row) {
                $this->rows[$row->id] = $row;
            }
        }

        $entries = new Collection;

        foreach ($ids as $id) {
            if ($this->rows[$id] ?? null) {
                $entries->put($id, $this->hydrate($this->rows[$id]));
            }
        }

        return $entries;
    }

    public function findByUri(string $uri, ?string $site = null): ?Entry
    {
        $query = $this->table()->where('uri', $uri);

        if ($site !== null) {
            $query->where('site', $site);
        }

        $row = $query
            ->orderByRaw("case when status = 'published' then 0 else 1 end")
            ->first();

        return $row ? $this->hydrate($this->remember($row)) : null;
    }

    public function query(): EntryQuery
    {
        return new DatabaseEntryQuery($this);
    }

    /**
     * Recompute every URI (e.g. after a collection route changed).
     */
    public function rebuild(?string $collection = null): int
    {
        $count = 0;
        $handles = $collection ? [$collection] : $this->collections->all()->keys()->all();

        foreach ($handles as $handle) {
            $model = $this->collections->find($handle);

            if (! $model) {
                continue;
            }

            $rows = $this->table()->where('collection', $handle)->get()->keyBy('id');
            $resolved = [];

            $resolve = function (string $id, array $stack = []) use (&$resolve, &$resolved, $rows, $model): ?string {
                if (array_key_exists($id, $resolved)) {
                    return $resolved[$id];
                }

                $row = $rows[$id];
                $parentUri = null;

                if ($model->structured() && $row->parent_id && isset($rows[$row->parent_id]) && ! in_array($row->parent_id, $stack, true)) {
                    $parentUri = $resolve($row->parent_id, [...$stack, $id]);
                }

                return $resolved[$id] = $this->uris->build($model, [
                    'id' => $id,
                    'slug' => $row->slug,
                    'date' => $row->date,
                    'parent' => $row->parent_id,
                    'site' => $row->site ?? null,
                    'data' => json_decode((string) $row->data, true) ?: [],
                ], $parentUri);
            };

            $updates = [];

            foreach ($rows as $id => $row) {
                $uri = $resolve((string) $id);
                $count++;

                if ($uri !== $row->uri) {
                    $updates[(string) $id] = $uri;
                }
            }

            // Free URIs that are about to be reused (the homepage moving from one entry to another).
            if ($updates !== []) {
                foreach (array_keys($updates) as $id) {
                    $this->table()->where('id', $id)->update(['uri' => null]);
                }

                foreach ($updates as $id => $uri) {
                    $this->table()->where('id', $id)->update(['uri' => $uri]);
                }
            }
        }

        $this->rows = [];

        return $count;
    }

    public function hydrate(object $row): Entry
    {
        $entry = Entry::make($row->collection)
            ->setId($row->id)
            ->setSite($row->site ?? 'default')
            ->setOrigin($row->origin_id ?? null)
            ->setSlug($row->slug)
            ->setStatus($row->status)
            ->setDate($row->date)
            ->setParent($row->parent_id)
            ->setOrder($row->order === null ? null : (int) $row->order)
            ->setBlueprint($row->blueprint)
            ->setData(json_decode((string) $row->data, true) ?: [])
            ->setUri($row->uri)
            ->setUpdatedAt($row->updated_at);

        return $this->inherit($entry);
    }

    private function inherit(Entry $entry): Entry
    {
        if (! $entry->originId()) {
            return $entry;
        }

        $overrides = array_keys($entry->data());
        $entry->setOverrideHandles($overrides);

        $originRow = $this->table()->where('id', $entry->originId())->first();

        if (! $originRow) {
            return $entry;
        }

        $origin = Entry::make($originRow->collection)
            ->setId($originRow->id)
            ->setSite($originRow->site ?? 'default')
            ->setData(json_decode((string) $originRow->data, true) ?: []);

        $merged = $origin->data();

        foreach ($entry->data() as $key => $value) {
            if ($entry->fieldIsLocalizable((string) $key)) {
                data_set($merged, $key, $value);
            }
        }

        if (is_array($entry->get('seo')) && $entry->fieldIsLocalizable('seo')) {
            $merged['seo'] = array_replace_recursive(
                is_array($merged['seo'] ?? null) ? $merged['seo'] : [],
                $entry->get('seo')
            );
        }

        return $entry->setData($merged);
    }

    public function remember(object $row): object
    {
        return $this->rows[$row->id] = $row;
    }

    protected function persist(Entry $entry, ?Entry $previous): void
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');

        $values = [
            'collection' => $entry->collectionHandle(),
            'site' => $entry->site(),
            'origin_id' => $entry->originId(),
            'slug' => $entry->slug(),
            'uri' => $entry->uri(),
            'status' => $entry->status(),
            'date' => $entry->date()?->format('Y-m-d H:i:s'),
            'parent_id' => $entry->parent(),
            'order' => $entry->order(),
            'blueprint' => $entry->blueprintHandle(),
            'data' => json_encode($entry->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => $now,
        ];

        if ($previous) {
            $this->table()->where('id', $entry->id())->update($values);
        } else {
            $this->table()->insert(['id' => $entry->id(), 'created_at' => $now] + $values);
        }

        unset($this->rows[$entry->id()]);
        $entry->setUpdatedAt($now);
    }

    protected function remove(Entry $entry): void
    {
        $this->table()->where('id', $entry->id())->delete();
        unset($this->rows[$entry->id()]);
    }
}
