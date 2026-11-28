<?php

declare(strict_types=1);

namespace Crom\Git;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Content\User;
use Crom\Events\AssetDeleted;
use Crom\Events\AssetSaved;
use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Events\GlobalSaved;
use Crom\Events\MenuDeleted;
use Crom\Events\MenuSaved;
use Crom\Events\SettingsSaved;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Navigation\Menu;
use Illuminate\Support\Facades\Auth;

/**
 * Queues Git commits for content events; GitManager flushes after the response.
 */
final class QueueCommits
{
    public function __construct(private readonly GitManager $git) {}

    public function handleEntrySaved(EntrySaved $event): void
    {
        $this->queue('Updated', 'entry', $this->entryTitle($event->entry));
    }

    public function handleEntryDeleted(EntryDeleted $event): void
    {
        $this->queue('Deleted', 'entry', $this->entryTitle($event->entry));
    }

    public function handleTermSaved(TermSaved $event): void
    {
        $this->queue('Updated', 'term', $this->termTitle($event->term));
    }

    public function handleTermDeleted(TermDeleted $event): void
    {
        $this->queue('Deleted', 'term', $this->termTitle($event->term));
    }

    public function handleGlobalSaved(GlobalSaved $event): void
    {
        $this->queue('Updated', 'global', $event->global->handle());
    }

    public function handleMenuSaved(MenuSaved $event): void
    {
        $this->queue('Updated', 'navigation', $this->menuTitle($event->menu));
    }

    public function handleMenuDeleted(MenuDeleted $event): void
    {
        $this->queue('Deleted', 'navigation', $this->menuTitle($event->menu));
    }

    public function handleSettingsSaved(SettingsSaved $event): void
    {
        $this->queue('Updated', 'settings', $event->handle);
    }

    public function handleAssetSaved(AssetSaved $event): void
    {
        $this->queue('Updated', 'asset', $event->asset->path());
    }

    public function handleAssetDeleted(AssetDeleted $event): void
    {
        $this->queue('Deleted', 'asset', $event->asset->path());
    }

    private function queue(string $action, string $type, string $title): void
    {
        $this->git->queue(new PendingChange($action, $type, $title, $this->userName()));
    }

    private function userName(): string
    {
        $user = Auth::guard('crom')->user();

        return $user instanceof User ? (trim((string) $user->name()) ?: $user->email()) : 'system';
    }

    private function entryTitle(Entry $entry): string
    {
        $title = trim($entry->title());

        return $title !== '' ? $title : (string) ($entry->slug() ?: $entry->id() ?: 'entry');
    }

    private function termTitle(Term $term): string
    {
        $title = trim($term->title());

        return $title !== '' ? $title : $term->slug();
    }

    private function menuTitle(Menu $menu): string
    {
        $title = trim((string) $menu->title());

        return $title !== '' ? $title : $menu->handle();
    }
}
