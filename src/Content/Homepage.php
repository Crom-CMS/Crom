<?php

declare(strict_types=1);

namespace Crom\Content;

use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Events\EntryDeleted;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use InvalidArgumentException;

/**
 * Chooses which entry of a structured collection is served at "/".
 * One homepage per site. The previous top-level "home" slug keeps working until a page is chosen.
 */
class Homepage
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly RedirectRepository $redirects,
    ) {}

    public function assign(Collection $collection, Entry $entry): void
    {
        if (! $entry->id() || $entry->collectionHandle() !== $collection->handle()) {
            throw new InvalidArgumentException('That entry is not in this collection.');
        }

        if (! $collection->structured() || ! $collection->expectsRoot()) {
            throw new InvalidArgumentException('This collection has no homepage.');
        }

        $site = $entry->site();

        if ($collection->homeEntryId($site) === $entry->id() && $entry->parent() === null && $entry->uri() === '/') {
            return;
        }

        $previousUri = $entry->published() ? $entry->uri() : null;
        $home = $collection->get('home');
        $home = is_array($home) ? $home : [];
        $home[$site] = $entry->id();

        $previousId = $collection->homeEntryId($site);
        $previous = is_string($previousId) && $previousId !== $entry->id()
            ? $this->entries->find($previousId)
            : null;

        if (! $previous) {
            $previous = $this->entries->query()
                ->whereCollection($collection->handle())
                ->whereSite($site)
                ->where('uri', '/')
                ->get()
                ->first(fn (Entry $candidate) => $candidate->id() !== $entry->id());
        }

        $collection->set('root', true)->set('home', $home)->save();

        // Release "/" before the new homepage takes it (the database unique key is site + uri).
        if ($previous) {
            $this->entries->save($previous);
        }

        if ($entry->parent() !== null) {
            $entry->setParent(null);
        }

        $entry->setOrder(0);
        $this->entries->save($entry);
        $this->entries->rebuild($collection->handle());

        if (is_string($previousUri) && $previousUri !== '/' && $previousUri !== '') {
            $this->redirects->put(new Redirect($previousUri, '/', 301));
        }
    }

    /**
     * Drop a deleted entry's homepage designation so the "home" slug can take "/" again.
     */
    public function released(EntryDeleted $event): void
    {
        $entry = $event->entry;

        if (! $entry->id()) {
            return;
        }

        $collection = $this->collections->find($entry->collectionHandle());

        if (! $collection) {
            return;
        }

        $home = $collection->get('home');
        $site = $entry->site();
        $cleared = false;

        if (is_string($home) && $home === $entry->id()) {
            $collection->forget('home');
            $cleared = true;
        } elseif (is_array($home) && ($home[$site] ?? null) === $entry->id()) {
            unset($home[$site]);

            if ($home === []) {
                $collection->forget('home');
            } else {
                $collection->set('home', $home);
            }

            $cleared = true;
        }

        if (! $cleared) {
            return;
        }

        $collection->save();
        $this->entries->rebuild($collection->handle());
    }
}
