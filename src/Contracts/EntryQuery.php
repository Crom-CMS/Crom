<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Entry;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Fluent entry query. Both storage drivers implement it with identical behaviour.
 *
 * Fields can be system fields (id, collection, slug, uri, status, date, parent,
 * order, blueprint, updated_at) or data fields, including dotted paths (seo.noindex).
 */
interface EntryQuery
{
    public const OPERATORS = ['=', '!=', '>', '>=', '<', '<=', 'like', 'in'];

    public function where(string $field, mixed $operator = null, mixed $value = null): static;

    public function whereIn(string $field, array $values): static;

    public function whereNotIn(string $field, array $values): static;

    public function whereNull(string $field): static;

    public function whereNotNull(string $field): static;

    /**
     * Match entries whose field is a list containing the value, or a single value equal to it.
     */
    public function whereContains(string $field, string|int $value): static;

    /**
     * @param  string|array<int, string>  $collections
     */
    public function whereCollection(string|array $collections): static;

    /**
     * Scope to a site handle, or "*" for every site (disables the default current-site scope).
     */
    public function whereSite(string $site): static;

    public function orderBy(string $field, string $direction = 'asc'): static;

    public function limit(?int $limit): static;

    public function offset(?int $offset): static;

    /**
     * Eager load the given "entries" fields for every result.
     *
     * @param  array<int, string>  $fields
     */
    public function with(array $fields): static;

    /**
     * @return Collection<int, Entry>
     */
    public function get(): Collection;

    public function first(): ?Entry;

    public function count(): int;

    public function paginate(int $perPage = 15, ?int $page = null, string $pageName = 'page'): LengthAwarePaginator;
}
