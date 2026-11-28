<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Blueprints\BlueprintRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Query\AbstractEntryQuery;
use Crom\Query\Fields;
use Illuminate\Database\Query\Builder;

/**
 * Compiles entry queries to SQL. Data fields map to JSON paths (data->seo->noindex).
 * Numeric and date data fields are cast when ordering so MySQL sorts them correctly.
 */
class DatabaseEntryQuery extends AbstractEntryQuery
{
    /** @var array<string, string>|null handle => fieldtype */
    private ?array $fieldTypes = null;

    public function __construct(private readonly DatabaseEntryRepository $repository) {}

    protected function execute(): array
    {
        $query = $this->compile();

        foreach ($this->effectiveOrders() as [$field, $direction]) {
            $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

            if ($this->shouldCastOrder($field)) {
                $query->orderByRaw($this->castExpression($field).' '.$direction);
            } else {
                $query->orderBy($this->column($field), $direction);
            }
        }

        if ($this->offset) {
            $query->offset($this->offset);
        }

        if ($this->limit !== null) {
            $query->limit($this->limit);
        } elseif ($this->offset) {
            $query->limit(PHP_INT_MAX);
        }

        return $query->get()
            ->map(fn (object $row) => $this->repository->hydrate($this->repository->remember($row)))
            ->all();
    }

    protected function executeCount(): int
    {
        return $this->compile()->count();
    }

    private function compile(): Builder
    {
        $query = $this->repository->table();

        foreach ($this->wheres as $where) {
            $column = $this->column($where['field']);

            match ($where['type']) {
                'basic' => $this->applyBasic($query, $where['field'], $column, (string) $where['operator'], $where['value']),
                'in' => $query->whereIn($column, $where['value']),
                'not_in' => $query->whereNotIn($column, $where['value']),
                'contains' => $query->whereJsonContains($column, $where['value']),
                'null' => $query->whereNull($column),
                'not_null' => $query->whereNotNull($column),
            };
        }

        return $query;
    }

    private function applyBasic(Builder $query, string $field, string $column, string $operator, mixed $value): void
    {
        $operator = $operator === '!=' ? '<>' : $operator;
        $driver = $query->getConnection()->getDriverName();
        $mysql = in_array($driver, ['mysql', 'mariadb'], true);

        // JSON_UNQUOTE on MySQL uses a binary collation — match the file driver's
        // case-insensitive LIKE by comparing LOWER() forms.
        if ($operator === 'like' && $mysql) {
            if (Fields::isSystem($field)) {
                $query->whereRaw('LOWER(`'.$column.'`) LIKE ?', [mb_strtolower((string) $value)]);
            } else {
                $query->whereRaw(
                    'LOWER(JSON_UNQUOTE(JSON_EXTRACT(data, '.$this->quote('$.'.$field).'))) LIKE ?',
                    [mb_strtolower((string) $value)]
                );
            }

            return;
        }

        // Numeric comparisons on JSON data: cast so "10" > "5" works on MySQL.
        if (! Fields::isSystem($field) && in_array($operator, ['>', '<', '>=', '<=', '=', '<>'], true) && is_numeric($value)) {
            $query->whereRaw($this->castExpression($field).' '.$operator.' ?', [(float) $value]);

            return;
        }

        $query->where($column, $operator, $value);
    }

    private function column(string $field): string
    {
        if (Fields::isSystem($field)) {
            return match ($field) {
                'parent' => 'parent_id',
                'origin' => 'origin_id',
                default => $field,
            };
        }

        return 'data->'.str_replace('.', '->', $field);
    }

    private function shouldCastOrder(string $field): bool
    {
        if (Fields::isSystem($field)) {
            return false;
        }

        $type = $this->fieldTypes()[$field] ?? null;

        if (in_array($type, ['integer', 'float', 'range', 'date', 'time'], true)) {
            return true;
        }

        // Without a blueprint type, cast when this query already compares the field numerically.
        foreach ($this->wheres as $where) {
            if (($where['field'] ?? null) !== $field || ($where['type'] ?? null) !== 'basic') {
                continue;
            }
            $op = (string) ($where['operator'] ?? '');
            if (in_array($op, ['>', '<', '>=', '<='], true) && is_numeric($where['value'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function castExpression(string $field): string
    {
        $path = '$.'.$field;
        $driver = $this->repository->table()->getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return 'CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '.$this->quote($path).')) AS DECIMAL(24, 8))';
        }

        // SQLite and others
        return 'CAST(json_extract(data, '.$this->quote($path).') AS REAL)';
    }

    private function quote(string $value): string
    {
        return $this->repository->table()->getConnection()->getPdo()->quote($value);
    }

    /**
     * @return array<string, string>
     */
    private function fieldTypes(): array
    {
        if ($this->fieldTypes !== null) {
            return $this->fieldTypes;
        }

        $types = [];
        $blueprints = app(BlueprintRepository::class);
        $repo = app(CollectionRepository::class);
        $models = $this->singleCollection()
            ? collect([$repo->find($this->singleCollection())])->filter()
            : $repo->all();

        foreach ($models as $collection) {
            foreach ($collection->blueprintHandles() as $handle) {
                foreach ($blueprints->forCollection($collection, $handle)->fields() as $field) {
                    $types[$field->handle()] ??= $field->type();
                }
            }
        }

        return $this->fieldTypes = $types;
    }
}
