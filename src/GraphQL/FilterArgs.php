<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Api\QueryFilters;
use Crom\Contracts\EntryQuery;
use Crom\Contracts\TermQuery;
use Illuminate\Http\Request;

/**
 * Apply GraphQL filter/sort arguments using the same ops as the REST API.
 */
final class FilterArgs
{
    /**
     * @param  array<string, mixed>|null  $filters  map of field or "field:op" => value
     * @param  string|null  $sort  comma-separated, "-field" for desc
     */
    public static function applyToEntries(EntryQuery $query, ?array $filters, ?string $sort): EntryQuery
    {
        $request = self::fakeRequest($filters, $sort);

        return QueryFilters::apply($query, $request);
    }

    /**
     * Terms use a simpler where API; support equality and contains via TermQuery when available.
     *
     * @param  array<string, mixed>|null  $filters
     */
    public static function applyToTerms(mixed $query, ?array $filters, ?string $sort): mixed
    {
        if (! is_object($query)) {
            return $query;
        }

        if (is_array($filters)) {
            foreach ($filters as $key => $value) {
                if (! is_string($key) || $key === '') {
                    continue;
                }
                $field = $key;
                $op = 'is';
                if (str_contains($key, ':')) {
                    [$field, $op] = explode(':', $key, 2);
                }
                $op = strtolower($op);
                $sqlOp = QueryFilters::OPS[$op] ?? null;
                if ($sqlOp === null || $field === '' || ! method_exists($query, 'where')) {
                    continue;
                }
                if ($sqlOp === 'like') {
                    $needle = (string) $value;
                    if (! str_contains($needle, '%')) {
                        $needle = '%'.$needle.'%';
                    }
                    $query->where($field, 'like', $needle);
                } elseif ($sqlOp === 'in' && method_exists($query, 'whereIn')) {
                    $values = is_array($value) ? $value : array_map('trim', explode(',', (string) $value));
                    $query->whereIn($field, $values);
                } elseif ($sqlOp === 'exists') {
                    $truthy = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($truthy === false || $value === '0' || $value === 0) {
                        method_exists($query, 'whereNull') ? $query->whereNull($field) : $query->where($field, '=', null);
                    } else {
                        method_exists($query, 'whereNotNull') ? $query->whereNotNull($field) : null;
                    }
                } else {
                    $query->where($field, $sqlOp, $value);
                }
            }
        }

        if (is_string($sort) && $sort !== '' && method_exists($query, 'orderBy')) {
            foreach (explode(',', $sort) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                $dir = str_starts_with($part, '-') ? 'desc' : 'asc';
                $field = ltrim($part, '-+');
                if ($field !== '') {
                    $query->orderBy($field, $dir);
                }
            }
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    private static function fakeRequest(?array $filters, ?string $sort): Request
    {
        $query = [];
        if (is_array($filters)) {
            $query['filter'] = $filters;
        }
        if (is_string($sort) && $sort !== '') {
            $query['sort'] = $sort;
        }

        return Request::create('/', 'GET', $query);
    }
}
