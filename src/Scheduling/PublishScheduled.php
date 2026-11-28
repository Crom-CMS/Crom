<?php

declare(strict_types=1);

namespace Crom\Scheduling;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Revisions\Revision;
use Crom\Revisions\RevisionManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Publishes / unpublishes entries whose publish_at / unpublish_at are due.
 * Used by the artisan command and by a throttled lazy check on front-end requests.
 */
class PublishScheduled
{
    public const LOCK_KEY = 'crom.publish-scheduled.lock';

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly RevisionManager $revisions,
    ) {}

    /**
     * @return array{published: int, unpublished: int}
     */
    public function run(bool $writeHeartbeat = true): array
    {
        $published = 0;
        $unpublished = 0;
        $now = Carbon::now();

        foreach ($this->collections->all() as $collection) {
            $candidates = $this->entries->query()
                ->whereCollection($collection->handle())
                ->whereSite('*')
                ->limit(500)
                ->get();

            foreach ($candidates as $entry) {
                if ($this->shouldPublish($entry, $now)) {
                    $this->publishDue($entry);
                    $published++;
                }

                if ($this->shouldUnpublish($entry, $now)) {
                    $entry->setStatus(Entry::DRAFT)->remove('unpublish_at');
                    $this->entries->save($entry);
                    $this->revisions->record($entry, Revision::ACTION_UNPUBLISH, __('Scheduled unpublish'));
                    $unpublished++;
                }
            }
        }

        if ($writeHeartbeat) {
            SchedulerHeartbeat::touch();
        }

        return compact('published', 'unpublished');
    }

    /**
     * At most once per minute (cache lock). Safe to call on every front-end request.
     *
     * @return array{published: int, unpublished: int}|null null when skipped
     */
    public function runLazy(): ?array
    {
        $lock = Cache::lock(self::LOCK_KEY, 55);

        if (! $lock->get()) {
            return null;
        }

        try {
            // Heartbeat is only written by the artisan command so Utilities can
            // distinguish cron from the lazy path.
            return $this->run(writeHeartbeat: false);
        } finally {
            $lock->release();
        }
    }

    private function shouldPublish(Entry $entry, Carbon $now): bool
    {
        $at = $entry->publishAt();

        if ($at === null || $at->gt($now)) {
            return false;
        }

        if ($this->revisions->hasWorkingCopy($entry)) {
            return true;
        }

        return ! $entry->published();
    }

    private function shouldUnpublish(Entry $entry, Carbon $now): bool
    {
        $at = $entry->unpublishAt();

        return $entry->published() && $at !== null && $at->lte($now);
    }

    private function publishDue(Entry $entry): void
    {
        if ($this->revisions->enabledFor($entry) && $this->revisions->hasWorkingCopy($entry)) {
            $this->revisions->publishWorkingCopy($entry, __('Scheduled publish'));
            $fresh = $this->entries->find((string) $entry->id()) ?? $entry;
            if ($fresh->get('publish_at') !== null) {
                $fresh->remove('publish_at');
                $this->entries->save($fresh);
            }

            return;
        }

        $entry->remove('publish_at')->setStatus(Entry::PUBLISHED);
        $this->entries->save($entry);
        $this->revisions->record($entry, Revision::ACTION_PUBLISH, __('Scheduled publish'));
    }
}
