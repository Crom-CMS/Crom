<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Collection as ContentCollection;
use Crom\Contracts\CollectionRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Collection definitions stored in crom_collections.
 */
class DatabaseCollectionRepository implements CollectionRepository
{
    /** @var Collection<string, ContentCollection>|null */
    private ?Collection $collections = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function all(): Collection
    {
        return $this->collections ??= $this->table()->get()
            ->mapWithKeys(fn (object $row) => [
                $row->handle => ContentCollection::make($row->handle, json_decode((string) $row->config, true) ?: []),
            ])
            ->sortBy(fn (ContentCollection $c) => $c->title());
    }

    public function find(string $handle): ?ContentCollection
    {
        return $this->all()->get($handle);
    }

    public function flush(): void
    {
        $this->collections = null;
    }

    public function save(ContentCollection $collection): ContentCollection
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $values = [
            'config' => json_encode($collection->config()),
            'updated_at' => $now,
        ];

        if ($this->table()->where('handle', $collection->handle())->exists()) {
            $this->table()->where('handle', $collection->handle())->update($values);
        } else {
            $this->table()->insert(['handle' => $collection->handle(), 'created_at' => $now] + $values);
        }

        $this->collections = null;

        return $collection;
    }

    public function delete(ContentCollection $collection): void
    {
        $this->table()->where('handle', $collection->handle())->delete();
        $this->collections = null;
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_collections');
    }
}
