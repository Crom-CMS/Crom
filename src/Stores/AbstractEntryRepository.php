<?php

declare(strict_types=1);

namespace Crom\Stores;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Events\EntrySaving;
use Crom\Routing\UriBuilder;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Driver-independent entry persistence rules: ids, slugs, URIs, tree integrity and events.
 */
abstract class AbstractEntryRepository implements EntryRepository
{
    public function __construct(
        protected CollectionRepository $collections,
        protected UriBuilder $uris,
        protected Dispatcher $events,
    ) {}

    /**
     * Write the entry to storage. $previous is the stored version (null when new).
     */
    abstract protected function persist(Entry $entry, ?Entry $previous): void;

    abstract protected function remove(Entry $entry): void;

    public function save(Entry $entry): Entry
    {
        $collection = $this->collections->find($entry->collectionHandle())
            ?? throw new InvalidArgumentException("Collection [{$entry->collectionHandle()}] does not exist.");

        $previous = $entry->id() ? $this->find($entry->id()) : null;

        $entry->setId($entry->id() ?: (string) Str::ulid());
        $entry->setSlug($entry->slug() ?: (Str::slug($entry->title()) ?: $entry->id()));
        $entry->setBlueprint($entry->blueprintHandle() ?: $collection->defaultBlueprint());

        if ($collection->dated() && ! $entry->date()) {
            $entry->setDate(Carbon::now()->startOfDay());
        }

        if (! $collection->structured()) {
            $entry->setParent(null);
        } else {
            $this->guardAgainstCycles($entry);

            if ($entry->order() === null) {
                $entry->setOrder($this->nextOrder($entry));
            }
        }

        $parentUri = $entry->parent() ? $this->find($entry->parent())?->uri() : null;

        $entry->setUri($this->uris->build($collection, [
            'id' => $entry->id(),
            'slug' => $entry->slug(),
            'date' => $entry->date(),
            'parent' => $entry->parent(),
            'site' => $entry->site(),
            'data' => $entry->data(),
        ], $parentUri));

        $this->events->dispatch(new EntrySaving($entry));

        $this->persist($entry, $previous);

        if ($collection->structured() && $previous && $previous->uri() !== $entry->uri()) {
            $this->updateDescendantUris($entry);
        }

        if ($previous === null && ! $entry->originId() && $collection->propagate()) {
            $this->propagate($entry, $collection);
        }

        $this->events->dispatch(new EntrySaved($entry));

        return $entry;
    }

    private function propagate(Entry $entry, \Crom\Content\Collection $collection): void
    {
        foreach ($collection->sites() as $siteHandle) {
            if ($siteHandle === $entry->site()) {
                continue;
            }

            $exists = $this->query()
                ->whereSite('*')
                ->whereCollection($entry->collectionHandle())
                ->where('site', $siteHandle)
                ->get()
                ->contains(fn (Entry $e) => $e->originId() === $entry->id());

            if ($exists) {
                continue;
            }

            $localization = Entry::make($entry->collectionHandle())
                ->setSite($siteHandle)
                ->setOrigin($entry->id())
                ->setSlug($entry->slug())
                ->setStatus(Entry::DRAFT)
                ->setDate($entry->date())
                ->setBlueprint($entry->blueprintHandle())
                ->setData([]);

            $this->save($localization);
        }
    }

    public function delete(Entry $entry): void
    {
        if ($entry->collection()?->structured()) {
            foreach ($this->children($entry) as $child) {
                $child->setParent($entry->parent())->setOrder(null);
                $this->save($child);
            }
        }

        $this->remove($entry);

        if ($this->appHasRevisions()) {
            app(\Crom\Revisions\RevisionManager::class)->deleteForEntry($entry);
        }

        $this->events->dispatch(new EntryDeleted($entry));
    }

    private function appHasRevisions(): bool
    {
        return app()->bound(\Crom\Contracts\RevisionRepository::class);
    }

    /**
     * Re-save children so their URIs follow the parent's new URI.
     */
    protected function updateDescendantUris(Entry $entry): void
    {
        foreach ($this->children($entry) as $child) {
            $this->save($child);
        }
    }

    /**
     * @return iterable<Entry>
     */
    protected function children(Entry $entry): iterable
    {
        return $this->query()
            ->whereCollection($entry->collectionHandle())
            ->where('parent', $entry->id())
            ->get();
    }

    private function nextOrder(Entry $entry): int
    {
        $query = $this->query()->whereCollection($entry->collectionHandle());
        $entry->parent() ? $query->where('parent', $entry->parent()) : $query->whereNull('parent');

        $last = $query->orderBy('order', 'desc')->first();

        return ($last?->order() ?? 0) + 1;
    }

    private function guardAgainstCycles(Entry $entry): void
    {
        $seen = [$entry->id() => true];
        $parentId = $entry->parent();

        while ($parentId !== null) {
            if (isset($seen[$parentId])) {
                throw new InvalidArgumentException('An entry cannot be nested under itself.');
            }

            $seen[$parentId] = true;
            $parentId = $this->find($parentId)?->parent();
        }
    }
}
