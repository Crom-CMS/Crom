<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Taxonomy;
use Crom\Contracts\TaxonomyRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Taxonomy definitions stored in crom_taxonomies.
 */
class DatabaseTaxonomyRepository implements TaxonomyRepository
{
    /** @var Collection<string, Taxonomy>|null */
    private ?Collection $taxonomies = null;

    public function __construct(private readonly ConnectionInterface $connection) {}

    public function all(): Collection
    {
        return $this->taxonomies ??= $this->table()->get()
            ->mapWithKeys(fn (object $row) => [
                $row->handle => Taxonomy::make($row->handle, json_decode((string) $row->config, true) ?: []),
            ])
            ->sortBy(fn (Taxonomy $taxonomy) => $taxonomy->title());
    }

    public function find(string $handle): ?Taxonomy
    {
        return $this->all()->get($handle);
    }

    public function save(Taxonomy $taxonomy): Taxonomy
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $values = [
            'config' => json_encode($taxonomy->config()),
            'updated_at' => $now,
        ];

        if ($this->table()->where('handle', $taxonomy->handle())->exists()) {
            $this->table()->where('handle', $taxonomy->handle())->update($values);
        } else {
            $this->table()->insert(['handle' => $taxonomy->handle(), 'created_at' => $now] + $values);
        }

        $this->taxonomies = null;

        return $taxonomy;
    }

    public function delete(Taxonomy $taxonomy): void
    {
        $this->table()->where('handle', $taxonomy->handle())->delete();
        $this->taxonomies = null;
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_taxonomies');
    }
}
