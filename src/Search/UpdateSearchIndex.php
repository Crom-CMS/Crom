<?php

declare(strict_types=1);

namespace Crom\Search;

use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Events\ResourceDeleted;
use Crom\Events\ResourceSaved;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Resources\ResourceManager;

/**
 * Keeps search indexes in sync with content events.
 */
final class UpdateSearchIndex
{
    public function __construct(private readonly SearchManager $search) {}

    public function handleEntrySaved(EntrySaved $event): void
    {
        if ($this->shouldUpdate()) {
            $this->search->updateEntry($event->entry);
        }
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        if ($this->shouldUpdate()) {
            $this->search->deleteEntry($event->entry);
        }
    }

    public function handleTermSaved(TermSaved $event): void
    {
        if ($this->shouldUpdate()) {
            $this->search->updateTerm($event->term);
        }
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        if ($this->shouldUpdate()) {
            $this->search->deleteTerm($event->term);
        }
    }

    public function handleResourceSaved(ResourceSaved $event): void
    {
        if (! $this->shouldUpdate()) {
            return;
        }

        $resource = app(ResourceManager::class)->find($event->handle);
        if ($resource) {
            $this->search->updateResource($resource, $event->model);
        }
    }

    public function handleResourceDeleted(ResourceDeleted $event): void
    {
        if (! $this->shouldUpdate()) {
            return;
        }

        $resource = app(ResourceManager::class)->find($event->handle);
        if ($resource) {
            $this->search->deleteResource($resource, $event->model);
        }
    }

    private function shouldUpdate(): bool
    {
        if (! filter_var(config('crom.search.auto_update', true), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        return $this->search->enabled();
    }
}
