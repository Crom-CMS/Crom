<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Contracts\MenuRepository;
use Crom\Events\MenuDeleted;
use Crom\Events\MenuSaved;
use Crom\Navigation\Menu;
use Crom\Sites\Sites;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;

/**
 * Navigation menus: content/navigation/{handle}.yaml, or
 * content/navigation/{site}/{handle}.yaml when multi-site is on (fallback to default / flat).
 */
class FileMenuRepository implements MenuRepository
{
    /** @var Collection<string, Menu>|null */
    private ?Collection $menus = null;

    public function __construct(private readonly string $contentPath) {}

    public function all(): Collection
    {
        return $this->menus ??= $this->load()->sortBy(fn (Menu $menu) => $menu->title());
    }

    public function find(string $handle): ?Menu
    {
        return $this->all()->get($handle);
    }

    public function save(Menu $menu): Menu
    {
        Files::atomicWrite($this->path($menu->handle()), Yaml::dump($menu->config()));
        $this->menus = null;
        Event::dispatch(new MenuSaved($menu));

        return $menu;
    }

    public function delete(Menu $menu): void
    {
        Files::delete($this->path($menu->handle()));
        $this->menus = null;
        Event::dispatch(new MenuDeleted($menu));
    }

    /**
     * @return Collection<string, Menu>
     */
    private function load(): Collection
    {
        $sites = app(Sites::class);
        $files = [];

        foreach (glob($this->directory(null).'/*.yaml') ?: [] as $file) {
            $files[basename($file, '.yaml')] = $file;
        }

        if ($sites->usesSiteFolders()) {
            $default = $sites->default()->handle();
            $current = $sites->current()->handle();

            foreach (glob($this->directory($default).'/*.yaml') ?: [] as $file) {
                $files[basename($file, '.yaml')] = $file;
            }

            if ($current !== $default) {
                foreach (glob($this->directory($current).'/*.yaml') ?: [] as $file) {
                    $files[basename($file, '.yaml')] = $file;
                }
            }
        }

        return (new Collection($files))->mapWithKeys(
            fn (string $file, string $handle) => [$handle => Menu::make($handle, (array) Yaml::parseFile($file))]
        );
    }

    private function path(string $handle): string
    {
        $sites = app(Sites::class);
        $site = $sites->usesSiteFolders() ? $sites->current()->handle() : null;

        return $this->directory($site).'/'.Files::safeHandle($handle).'.yaml';
    }

    private function directory(?string $site): string
    {
        $base = $this->contentPath.'/navigation';

        return $site ? $base.'/'.Files::safeHandle($site) : $base;
    }
}
