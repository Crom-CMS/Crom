<?php

declare(strict_types=1);

namespace Crom\Seo\SocialImage;

use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Events\GlobalSaved;
use Crom\Events\ResourceDeleted;
use Crom\Events\ResourceSaved;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Resources\ResourceManager;
use Crom\StaticCaching\StaticCache;

/**
 * Bust OG image disk cache (and static cache for the PNG URL) on content/settings changes.
 */
final class InvalidateSocialImages
{
    public function __construct(
        private readonly SocialImageService $images,
        private readonly StaticCache $static,
        private readonly ResourceManager $resources,
    ) {}

    public function handleEntrySaved(EntrySaved $event): void
    {
        $this->images->invalidateEntry($event->entry);
        $this->forgetUrl($this->images->entryUrl($event->entry));
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        $this->images->invalidateEntry($event->entry);
        $this->forgetUrl($this->images->entryUrl($event->entry));
    }

    public function handleTermSaved(TermSaved $event): void
    {
        $this->images->invalidateTerm($event->term);
        $this->forgetUrl($this->images->termUrl($event->term));
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        $this->images->invalidateTerm($event->term);
        $this->forgetUrl($this->images->termUrl($event->term));
    }

    public function handleResourceSaved(ResourceSaved $event): void
    {
        $resource = $this->resources->find($event->handle);
        if (! $resource) {
            return;
        }
        $this->images->invalidateResource($resource, $event->model);
        $this->forgetUrl($this->images->resourceUrl($resource, $event->model));
    }

    public function handleResourceDeleted(ResourceDeleted $event): void
    {
        $resource = $this->resources->find($event->handle);
        if (! $resource) {
            return;
        }
        $this->images->invalidateResource($resource, $event->model);
        $this->forgetUrl($this->images->resourceUrl($resource, $event->model));
    }

    public function handleGlobalSaved(GlobalSaved $event): void
    {
        if ($event->global->handle() !== 'seo') {
            return;
        }

        $this->images->flush();
        $this->static->forgetMatching('*/!/crom/og/*');
    }

    private function forgetUrl(string $url): void
    {
        $this->static->forget($url);
    }
}
