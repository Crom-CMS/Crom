<?php

declare(strict_types=1);

namespace Crom\Api;

use Crom\Contracts\EntryQuery;
use Illuminate\Http\Request;

/**
 * Apply REST filter[] / sort query params to an EntryQuery.
 */
final class QueryFilters
{
    /** @var array<string, string> */
    public const OPS = [
        'is' => '=',
        'not' => '!=',
        'gt' => '>',
        'gte' => '>=',
        'lt' => '<',
        'lte' => '<=',
        'contains' => 'like',
        'in' => 'in',
        'exists' => 'exists',
    ];

    public static function apply(EntryQuery $query, Request $request): EntryQuery
    {
        $filters = $request->query('filter', []);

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
                $sqlOp = self::OPS[$op] ?? null;

                if ($sqlOp === null || $field === '') {
                    continue;
                }

                if ($sqlOp === 'exists') {
                    $truthy = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($truthy === false || $value === '0' || $value === 0) {
                        $query->whereNull($field);
                    } else {
                        $query->whereNotNull($field);
                    }

                    continue;
                }

                if ($sqlOp === 'in') {
                    $values = is_array($value)
                        ? $value
                        : array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn ($v) => $v !== ''));
                    $query->whereIn($field, $values);

                    continue;
                }

                if ($sqlOp === 'like') {
                    $needle = (string) $value;
                    if (! str_contains($needle, '%') && ! str_contains($needle, '_')) {
                        $needle = '%'.$needle.'%';
                    }
                    $query->where($field, 'like', $needle);

                    continue;
                }

                $query->where($field, $sqlOp, $value);
            }
        }

        $sort = $request->query('sort');

        if (is_string($sort) && $sort !== '') {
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
}
