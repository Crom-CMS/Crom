<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Entry;
use Crom\Contracts\RevisionRepository;
use Crom\Revisions\Revision;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Revisions in the crom_revisions table (working copies flagged with working=1).
 */
class DatabaseRevisionRepository implements RevisionRepository
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    public function forEntry(Entry $entry): Collection
    {
        return $this->table()
            ->where('entry_id', $entry->id())
            ->where('working', false)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $row) => $this->hydrate($row));
    }

    public function find(string $id): ?Revision
    {
        $row = $this->table()->where('id', $id)->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function workingCopy(Entry $entry): ?Revision
    {
        $row = $this->table()
            ->where('entry_id', $entry->id())
            ->where('working', true)
            ->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function save(Revision $revision): Revision
    {
        if ($revision->working()) {
            $this->table()
                ->where('entry_id', $revision->entryId())
                ->where('working', true)
                ->delete();
        }

        $this->table()->updateOrInsert(['id' => $revision->id()], [
            'entry_id' => $revision->entryId(),
            'collection' => $revision->collection(),
            'site' => $revision->site(),
            'user_id' => $revision->userId(),
            'action' => $revision->action(),
            'message' => $revision->message(),
            'working' => $revision->working(),
            'snapshot' => json_encode($revision->snapshot()),
            'created_at' => $revision->date()->format('Y-m-d H:i:s'),
        ]);

        return $revision;
    }

    public function delete(Revision $revision): void
    {
        $this->table()->where('id', $revision->id())->delete();
    }

    public function deleteWorkingCopy(Entry $entry): void
    {
        $this->table()->where('entry_id', $entry->id())->where('working', true)->delete();
    }

    public function deleteForEntry(Entry $entry): void
    {
        $this->table()->where('entry_id', $entry->id())->delete();
    }

    public function prune(Entry $entry, int $keep): int
    {
        $ids = $this->table()
            ->where('entry_id', $entry->id())
            ->where('working', false)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->slice($keep)
            ->values();

        if ($ids->isEmpty()) {
            return 0;
        }

        return $this->table()->whereIn('id', $ids)->delete();
    }

    private function hydrate(object $row): Revision
    {
        return new Revision(
            $row->id,
            $row->entry_id,
            $row->collection,
            $row->site,
            $row->action,
            Carbon::parse($row->created_at),
            (array) json_decode((string) $row->snapshot, true),
            $row->user_id,
            $row->message,
            (bool) $row->working,
        );
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_revisions');
    }
}
