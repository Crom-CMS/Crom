<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\GlobalSet;
use Crom\Contracts\GlobalRepository;
use Crom\Events\GlobalSaved;
use Crom\Sites\Sites;
use Crom\Stores\File\FileGlobalRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Global sets in crom_globals. Site-aware when a site column exists: current site
 * overlays the default site's values.
 */
class DatabaseGlobalRepository implements GlobalRepository
{
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly Dispatcher $events,
    ) {}

    public function all(): Collection
    {
        $sites = app(Sites::class);
        $merged = [];

        if (SchemaHasSite::globals($this->connection) && $sites->enabled()) {
            $current = $sites->current()->handle();
            $default = $sites->default()->handle();
            $defaults = [];
            $currents = [];

            foreach ($this->table()->whereIn('site', array_unique([$current, $default]))->get() as $row) {
                $payload = [
                    'title' => $row->title,
                    'blueprint' => $row->blueprint,
                    'data' => json_decode((string) $row->data, true) ?: [],
                ];

                if (($row->site ?? 'default') === $default) {
                    $defaults[$row->handle] = $payload;
                }

                if (($row->site ?? 'default') === $current) {
                    $currents[$row->handle] = $payload;
                }
            }

            foreach (array_unique([...array_keys($defaults), ...array_keys($currents)]) as $handle) {
                $base = $defaults[$handle] ?? ['title' => null, 'blueprint' => null, 'data' => []];
                $over = $currents[$handle] ?? null;
                $merged[$handle] = $over
                    ? [
                        'title' => $over['title'] ?? $base['title'],
                        'blueprint' => $over['blueprint'] ?? $base['blueprint'],
                        'data' => array_replace_recursive($base['data'], $over['data']),
                    ]
                    : $base;
            }
        } else {
            foreach ($this->table()->orderBy('handle')->get() as $row) {
                $merged[$row->handle] = [
                    'title' => $row->title,
                    'blueprint' => $row->blueprint,
                    'data' => json_decode((string) $row->data, true) ?: [],
                ];
            }
        }

        $sets = new Collection;

        foreach ($merged as $handle => $raw) {
            $sets->put($handle, new GlobalSet(
                $handle,
                $raw['title'] ?: (FileGlobalRepository::BUILT_IN[$handle] ?? null),
                $raw['blueprint'],
                $raw['data'],
            ));
        }

        foreach (FileGlobalRepository::BUILT_IN as $handle => $title) {
            if (! $sets->has($handle)) {
                $sets->put($handle, new GlobalSet($handle, $title, $handle));
            }
        }

        return $sets;
    }

    public function find(string $handle): ?GlobalSet
    {
        return $this->all()->get($handle) ?? (
            isset(FileGlobalRepository::BUILT_IN[$handle])
                ? new GlobalSet($handle, FileGlobalRepository::BUILT_IN[$handle], $handle)
                : null
        );
    }

    public function save(GlobalSet $global): GlobalSet
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $site = app(Sites::class)->current()->handle();
        $values = [
            'title' => $global->title(),
            'blueprint' => $global->blueprintHandle() !== $global->handle() ? $global->blueprintHandle() : null,
            'data' => json_encode($global->data()),
            'updated_at' => $now,
        ];

        $query = $this->table()->where('handle', $global->handle());

        if (SchemaHasSite::globals($this->connection)) {
            $values['site'] = $site;
            $query->where('site', $site);
        }

        if ($query->exists()) {
            $query->update($values);
        } else {
            $this->table()->insert(['handle' => $global->handle(), 'created_at' => $now] + $values);
        }

        $this->events->dispatch(new GlobalSaved($global));

        return $global;
    }

    public function delete(GlobalSet $global): void
    {
        $query = $this->table()->where('handle', $global->handle());

        if (SchemaHasSite::globals($this->connection)) {
            $query->where('site', app(Sites::class)->current()->handle());
        }

        $query->delete();
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_globals');
    }
}
