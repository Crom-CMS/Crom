<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Contracts\MenuRepository;
use Crom\Events\MenuDeleted;
use Crom\Events\MenuSaved;
use Crom\Navigation\Menu;
use Crom\Sites\Sites;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;

/**
 * Navigation menus in crom_menus (per-site when the site column exists).
 */
class DatabaseMenuRepository implements MenuRepository
{
    /** @var Collection<string, Menu>|null */
    private ?Collection $menus = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function all(): Collection
    {
        if ($this->menus) {
            return $this->menus;
        }

        $sites = app(Sites::class);
        $current = $sites->current()->handle();
        $default = $sites->default()->handle();
        $byHandle = [];

        $query = $this->table();

        if (SchemaHasSite::menus($this->connection) && $sites->enabled()) {
            $query->whereIn('site', array_unique([$current, $default]));
        }

        foreach ($query->get() as $row) {
            $site = $row->site ?? 'default';
            $existing = $byHandle[$row->handle] ?? null;

            if (! $existing || $site === $current) {
                $byHandle[$row->handle] = Menu::make($row->handle, json_decode((string) $row->config, true) ?: []);
            }
        }

        return $this->menus = (new Collection($byHandle))->sortBy(fn (Menu $menu) => $menu->title());
    }

    public function find(string $handle): ?Menu
    {
        return $this->all()->get($handle);
    }

    public function save(Menu $menu): Menu
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $site = app(Sites::class)->current()->handle();
        $values = [
            'config' => json_encode($menu->config()),
            'updated_at' => $now,
        ];

        $query = $this->table()->where('handle', $menu->handle());

        if (SchemaHasSite::menus($this->connection)) {
            $values['site'] = $site;
            $query->where('site', $site);
        }

        if ($query->exists()) {
            $query->update($values);
        } else {
            $this->table()->insert(['handle' => $menu->handle(), 'created_at' => $now] + $values);
        }

        $this->menus = null;
        Event::dispatch(new MenuSaved($menu));

        return $menu;
    }

    public function delete(Menu $menu): void
    {
        $query = $this->table()->where('handle', $menu->handle());

        if (SchemaHasSite::menus($this->connection)) {
            $query->where('site', app(Sites::class)->current()->handle());
        }

        $query->delete();
        $this->menus = null;
        Event::dispatch(new MenuDeleted($menu));
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_menus');
    }
}
