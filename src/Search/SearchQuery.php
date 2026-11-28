<?php

declare(strict_types=1);

namespace Crom\Search;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Fluent search API returned by Crom::search($index).
 */
class SearchQuery
{
    private string $query = '';

    private ?string $site = null;

    private int $limit = 100;

    public function __construct(
        private readonly SearchManager $manager,
        private readonly string $index,
    ) {}

    public function query(string $query): static
    {
        $this->query = $query;

        return $this;
    }

    public function site(?string $site): static
    {
        $this->site = $site;

        return $this;
    }

    public function limit(int $limit): static
    {
        $this->limit = max(1, $limit);

        return $this;
    }

    /**
     * @return Collection<int, SearchResult>
     */
    public function get(): Collection
    {
        return $this->manager->search($this->index, $this->query, $this->site, $this->limit);
    }

    public function paginate(int $perPage = 10, int $page = 1): LengthAwarePaginator
    {
        $all = $this->manager->search($this->index, $this->query, $this->site, 1000);
        $page = max(1, $page);
        $items = $all->forPage($page, $perPage)->values();

        return new LengthAwarePaginator($items, $all->count(), $perPage, $page);
    }
}
