<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Entry;
use Crom\Revisions\Revision;
use Illuminate\Support\Collection;

/**
 * Stores entry revisions and optional working copies (file or database).
 */
interface RevisionRepository
{
    /**
     * @return Collection<int, Revision> newest first (excludes the working copy)
     */
    public function forEntry(Entry $entry): Collection;

    public function find(string $id): ?Revision;

    public function workingCopy(Entry $entry): ?Revision;

    public function save(Revision $revision): Revision;

    public function delete(Revision $revision): void;

    public function deleteWorkingCopy(Entry $entry): void;

    public function deleteForEntry(Entry $entry): void;

    /**
     * Drop oldest non-working revisions beyond $keep.
     */
    public function prune(Entry $entry, int $keep): int;
}
