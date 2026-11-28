<?php

declare(strict_types=1);

namespace Crom\Query;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryQuery;
use Crom\Contracts\EntryRepository;
use Crom\Sites\Sites;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Collects query constraints; drivers only implement execution.
 */
abstract class AbstractEntryQuery implements EntryQuery
{
    /** @var array<int, array{type: string, field: string, operator?: string, value?: mixed}> */
    protected array $wheres = [];

    /** @var array<int, array{0: string, 1: string}> */
    protected array $orders = [];

    protected ?int $limit = null;

    protected ?int $offset = null;

    /** @var array<int, string> */
    protected array $with = [];

    protected bool $skipSiteScope = false;

    /**
     * @return array<int, Entry>
     */
    abstract protected function execute(): array;

    abstract protected function executeCount(): int;

    /**
     * Ensure the current site is applied unless the query already targets site(s).
     */
    protected function applySiteScope(): void
    {
        if ($this->skipSiteScope) {
            return;
        }

        foreach ($this->wheres as $where) {
            if (($where['field'] ?? null) === 'site') {
                return;
            }
        }

        $this->where('site', app(Sites::class)->current()->handle());
    }

    public function where(string $field, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        $operator = strtolower((string) $operator);

        if (! in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Unsupported operator [{$operator}].");
        }

        if ($operator === 'in') {
            return $this->whereIn($field, (array) $value);
        }

        if ($value === null && in_array($operator, ['=', '!='], true)) {
            return $operator === '=' ? $this->whereNull($field) : $this->whereNotNull($field);
        }

        $field = Fields::normalize($field);
        $this->wheres[] = [
            'type' => 'basic',
            'field' => $field,
            'operator' => $operator,
            'value' => Fields::normalizeValue($field, $value),
        ];

        return $this;
    }

    public function whereIn(string $field, array $values): static
    {
        return $this->addIn('in', $field, $values);
    }

    public function whereNotIn(string $field, array $values): static
    {
        return $this->addIn('not_in', $field, $values);
    }

    public function whereNull(string $field): static
    {
        $this->wheres[] = ['type' => 'null', 'field' => Fields::normalize($field)];

        return $this;
    }

    public function whereNotNull(string $field): static
    {
        $this->wheres[] = ['type' => 'not_null', 'field' => Fields::normalize($field)];

        return $this;
    }

    public function whereContains(string $field, string|int $value): static
    {
        $this->wheres[] = ['type' => 'contains', 'field' => Fields::normalize($field), 'value' => $value];

        return $this;
    }

    public function whereCollection(string|array $collections): static
    {
        $collections = (array) $collections;

        return count($collections) === 1
            ? $this->where('collection', reset($collections))
            : $this->whereIn('collection', $collections);
    }

    public function whereSite(string $site): static
    {
        if ($site === '*') {
            $this->skipSiteScope = true;

            return $this;
        }

        $this->skipSiteScope = true;

        return $this->where('site', $site);
    }

    public function orderBy(string $field, string $direction = 'asc'): static
    {
        $this->orders[] = [Fields::normalize($field), strtolower($direction) === 'desc' ? 'desc' : 'asc'];

        return $this;
    }

    public function limit(?int $limit): static
    {
        $this->limit = $limit === null ? null : max(0, $limit);

        return $this;
    }

    public function offset(?int $offset): static
    {
        $this->offset = $offset === null ? null : max(0, $offset);

        return $this;
    }

    public function with(array $fields): static
    {
        $this->with = array_values(array_unique([...$this->with, ...$fields]));

        return $this;
    }

    public function get(): Collection
    {
        $this->applySiteScope();
        $entries = $this->execute();

        if ($this->with !== [] && $entries !== []) {
            $this->eagerLoad($entries);
        }

        return new Collection($entries);
    }

    public function first(): ?Entry
    {
        return (clone $this)->limit(1)->get()->first();
    }

    public function count(): int
    {
        $this->applySiteScope();

        return $this->executeCount();
    }

    public function paginate(int $perPage = 15, ?int $page = null, string $pageName = 'page'): LengthAwarePaginator
    {
        $page = max(1, $page ?? Paginator::resolveCurrentPage($pageName));
        $total = $this->count();
        $items = (clone $this)->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]);
    }

    /**
     * Explicit orders, or the collection's default sort, always followed by id as a tie-breaker.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function effectiveOrders(): array
    {
        $orders = $this->orders;

        if ($orders === [] && ($collection = $this->singleCollection())) {
            $model = app(CollectionRepository::class)->find($collection);

            if ($model) {
                $orders[] = $model->sort();
            }
        }

        $orders[] = ['id', 'asc'];

        return $orders;
    }

    protected function singleCollection(): ?string
    {
        foreach ($this->wheres as $where) {
            if ($where['field'] === 'collection' && $where['type'] === 'basic' && $where['operator'] === '=') {
                return (string) $where['value'];
            }
        }

        return null;
    }

    /**
     * Load every referenced entry of the eager-loaded fields in one batch so augmentation hits the identity map.
     *
     * @param  array<int, Entry>  $entries
     */
    protected function eagerLoad(array $entries): void
    {
        $ids = [];

        foreach ($entries as $entry) {
            foreach ($this->with as $field) {
                foreach ((array) $entry->get($field) as $id) {
                    if (is_string($id) && $id !== '') {
                        $ids[$id] = true;
                    }
                }
            }
        }

        if ($ids !== []) {
            app(EntryRepository::class)->findMany(array_keys($ids));
        }
    }

    private function addIn(string $type, string $field, array $values): static
    {
        $field = Fields::normalize($field);
        $this->wheres[] = [
            'type' => $type,
            'field' => $field,
            'value' => array_values(array_map(fn ($v) => Fields::normalizeValue($field, $v), $values)),
        ];

        return $this;
    }
}
