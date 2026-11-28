<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Entry;
use Illuminate\Support\Collection;

/**
 * Storage for entries.
 */
interface EntryRepository
{
    public function find(string $id): ?Entry;

    /**
     * @param  array<int, string>  $ids
     * @return Collection<string, Entry> keyed by id
     */
    public function findMany(array $ids): Collection;

    public function findByUri(string $uri, ?string $site = null): ?Entry;

    public function query(): EntryQuery;

    public function save(Entry $entry): Entry;

    public function delete(Entry $entry): void;

    /**
     * Rebuild derived data (index, URIs). Returns the number of entries processed.
     */
    public function rebuild(?string $collection = null): int;
}
