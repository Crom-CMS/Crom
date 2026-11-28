<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryQuery;
use Crom\Index\EntryIndex;
use Crom\Routing\UriBuilder;
use Crom\Stores\AbstractEntryRepository;
use Crom\Support\Files;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Entries stored as Markdown files under content/collections/{collection}/, queried through the Crom index.
 */
class FileEntryRepository extends AbstractEntryRepository
{
    public function __construct(
        CollectionRepository $collections,
        UriBuilder $uris,
        Dispatcher $events,
        private readonly EntryIndex $index,
        private readonly EntryFiles $files,
    ) {
        parent::__construct($collections, $uris, $events);
    }

    public function index(): EntryIndex
    {
        return $this->index;
    }

    public function find(string $id): ?Entry
    {
        $record = $this->index->locate($id);

        return $record ? $this->hydrate($record) : null;
    }

    public function findMany(array $ids): Collection
    {
        $entries = new Collection;

        foreach ($ids as $id) {
            if ($entry = $this->find($id)) {
                $entries->put($id, $entry);
            }
        }

        return $entries;
    }

    public function findByUri(string $uri, ?string $site = null): ?Entry
    {
        $record = $this->index->locateByUri($uri, $site);

        return $record ? $this->hydrate($record) : null;
    }

    public function query(): EntryQuery
    {
        return new FileEntryQuery($this, $this->index);
    }

    public function rebuild(?string $collection = null): int
    {
        return $this->index->rebuild($collection);
    }

    /**
     * Turn an index record into an Entry, reading the body from disk.
     */
    public function hydrate(array $record): Entry
    {
        $collection = $this->collections->find($record['collection']);
        $data = $record['data'];

        if ($collection && is_file($record['path'])) {
            $data = $this->files->read($record['path'], $collection)['data'];
        }

        $entry = Entry::make($record['collection'])
            ->setId($record['id'])
            ->setSite((string) ($record['site'] ?? 'default'))
            ->setOrigin($record['origin'] ?? null)
            ->setSlug($record['slug'])
            ->setStatus($record['status'])
            ->setDate($record['date'])
            ->setParent($record['parent'])
            ->setOrder($record['order'])
            ->setBlueprint($record['blueprint'])
            ->setData($data)
            ->setUri($record['uri'])
            ->setUpdatedAt($record['updated_at'])
            ->setPath($record['path']);

        return $this->inherit($entry);
    }

    private function inherit(Entry $entry): Entry
    {
        if (! $entry->originId()) {
            return $entry;
        }

        $overrides = array_keys($entry->data());
        $entry->setOverrideHandles($overrides);

        $origin = $this->findWithoutInheritance($entry->originId());

        if (! $origin) {
            return $entry;
        }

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

    private function findWithoutInheritance(string $id): ?Entry
    {
        $record = $this->index->locate($id);

        if (! $record) {
            return null;
        }

        $collection = $this->collections->find($record['collection']);
        $data = $record['data'];

        if ($collection && is_file($record['path'])) {
            $data = $this->files->read($record['path'], $collection)['data'];
        }

        return Entry::make($record['collection'])
            ->setId($record['id'])
            ->setSite((string) ($record['site'] ?? 'default'))
            ->setOrigin(null)
            ->setSlug($record['slug'])
            ->setStatus($record['status'])
            ->setDate($record['date'])
            ->setParent($record['parent'])
            ->setOrder($record['order'])
            ->setBlueprint($record['blueprint'])
            ->setData($data)
            ->setUri($record['uri'])
            ->setUpdatedAt($record['updated_at'])
            ->setPath($record['path']);
    }

    protected function persist(Entry $entry, ?Entry $previous): void
    {
        $collection = $this->collections->find($entry->collectionHandle());
        $path = $this->files->pathFor($entry, $collection);

        foreach ($this->index->records($collection->handle()) as $id => $record) {
            if ($record['path'] === $path && $id !== $entry->id()) {
                throw new InvalidArgumentException(__('The slug [:slug] is already used in this collection.', ['slug' => $entry->slug()]));
            }
        }

        $this->files->write($entry, $collection, $path);

        $oldPath = $previous?->path();

        if ($oldPath && $oldPath !== $path) {
            Files::delete($oldPath);
            $this->files->forget($oldPath);
        }

        if ($previous && $previous->collectionHandle() !== $entry->collectionHandle()) {
            $this->index->forget($previous->collectionHandle(), $previous->id());
        }

        $record = $this->files->read($path, $collection);
        $this->index->put($record);

        $entry->setPath($path)->setUpdatedAt($record['updated_at']);
    }

    protected function remove(Entry $entry): void
    {
        $record = $this->index->locate((string) $entry->id());
        $path = $record['path'] ?? $entry->path();

        if ($path) {
            Files::delete($path);
            $this->files->forget($path);
        }

        $this->index->forget($entry->collectionHandle(), (string) $entry->id());
    }

    /**
     * The index recomputes every URI in the collection whenever it changes.
     */
    protected function updateDescendantUris(Entry $entry): void {}
}
