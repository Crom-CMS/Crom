<?php

declare(strict_types=1);

namespace Crom\Revisions;

use Crom\Content\Entry;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\RevisionRepository;
use Crom\Content\User;
use Illuminate\Support\Facades\Auth;

/**
 * High-level revisions API: snapshots, working copies, restore, prune.
 */
class RevisionManager
{
    public function __construct(private readonly RevisionRepository $revisions) {}

    public function enabledFor(Entry $entry): bool
    {
        if (! filter_var(config('crom.revisions.enabled', true), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        return $entry->collection()?->revisionsEnabled() ?? true;
    }

    public function snapshot(Entry $entry): array
    {
        return [
            'slug' => $entry->slug(),
            'status' => $entry->status(),
            'date' => $entry->date()?->format($entry->hasTime() ? 'Y-m-d H:i' : 'Y-m-d'),
            'parent' => $entry->parent(),
            'order' => $entry->order(),
            'blueprint' => $entry->blueprintHandle(),
            'data' => $entry->data(),
        ];
    }

    public function applySnapshot(Entry $entry, array $snapshot): Entry
    {
        $data = (array) ($snapshot['data'] ?? []);

        $entry->setData($data)
            ->setSlug($snapshot['slug'] ?? $entry->slug())
            ->setStatus((string) ($snapshot['status'] ?? $entry->status()))
            ->setBlueprint($snapshot['blueprint'] ?? $entry->blueprintHandle())
            ->setParent($snapshot['parent'] ?? null)
            ->setOrder(isset($snapshot['order']) ? (int) $snapshot['order'] : $entry->order());

        if (array_key_exists('date', $snapshot)) {
            $entry->setDate($snapshot['date']);
        }

        return $entry;
    }

    public function record(Entry $entry, string $action, ?string $message = null, ?User $user = null): ?Revision
    {
        if (! $this->enabledFor($entry) || ! $entry->id()) {
            return null;
        }

        $revision = Revision::make(
            $entry->id(),
            $entry->collectionHandle(),
            $entry->site(),
            $action,
            $this->snapshot($entry),
            ($user ?? Auth::guard('crom')->user())?->id(),
            $message,
        );

        $this->revisions->save($revision);
        $this->revisions->prune($entry, max(1, (int) config('crom.revisions.keep', 50)));

        return $revision;
    }

    public function workingCopy(Entry $entry): ?Revision
    {
        return $entry->id() ? $this->revisions->workingCopy($entry) : null;
    }

    public function hasWorkingCopy(Entry $entry): bool
    {
        return $this->workingCopy($entry) !== null;
    }

    /**
     * Save edits to a working copy (live entry unchanged) and record a history revision.
     */
    public function saveWorkingCopy(Entry $entry, array $snapshot, ?string $message = null, ?User $user = null): Revision
    {
        $userId = ($user ?? Auth::guard('crom')->user())?->id();

        $existing = $this->revisions->workingCopy($entry);
        $working = $existing
            ? $existing->setSnapshot($snapshot)->setAction(Revision::ACTION_SAVE)->setMessage($message)->setDate(now())
            : Revision::make(
                $entry->id(),
                $entry->collectionHandle(),
                $entry->site(),
                Revision::ACTION_SAVE,
                $snapshot,
                $userId,
                $message,
                true,
            );

        if ($existing) {
            $working->setWorking(true);
        }

        $this->revisions->save($working);

        $history = Revision::make(
            $entry->id(),
            $entry->collectionHandle(),
            $entry->site(),
            Revision::ACTION_SAVE,
            $snapshot,
            $userId,
            $message,
        );
        $this->revisions->save($history);
        $this->revisions->prune($entry, max(1, (int) config('crom.revisions.keep', 50)));

        return $working;
    }

    public function discardWorkingCopy(Entry $entry): void
    {
        $this->revisions->deleteWorkingCopy($entry);
    }

    /**
     * Apply the working copy (or current entry) to the live entry and publish.
     */
    public function publishWorkingCopy(Entry $entry, ?string $message = null, ?User $user = null): Entry
    {
        $working = $this->revisions->workingCopy($entry);

        if ($working) {
            $this->applySnapshot($entry, $working->snapshot());
            $this->revisions->deleteWorkingCopy($entry);
        }

        $entry->setStatus(Entry::PUBLISHED);
        app(EntryRepository::class)->save($entry);
        $this->record($entry, Revision::ACTION_PUBLISH, $message, $user);

        return $entry;
    }

    public function restore(Entry $entry, Revision $revision, ?string $message = null, ?User $user = null): Entry
    {
        $this->applySnapshot($entry, $revision->snapshot());

        if ($this->enabledFor($entry) && $entry->published()) {
            $this->saveWorkingCopy($entry, $this->snapshot($entry), $message ?? __('Restored revision'), $user);

            return $entry;
        }

        app(EntryRepository::class)->save($entry);
        $this->record($entry, Revision::ACTION_RESTORE, $message ?? __('Restored revision'), $user);

        return $entry;
    }

    /**
     * @return Collection<int, Revision>
     */
    public function history(Entry $entry)
    {
        return $this->revisions->forEntry($entry);
    }

    public function find(string $id): ?Revision
    {
        return $this->revisions->find($id);
    }

    /**
     * @return list<array{field: string, from: mixed, to: mixed, type: string, summary: string}>
     */
    public function diff(Revision $a, Revision $b): array
    {
        return Diff::compare($a->snapshot(), $b->snapshot());
    }

    public function deleteForEntry(Entry $entry): void
    {
        $this->revisions->deleteForEntry($entry);
    }
}
