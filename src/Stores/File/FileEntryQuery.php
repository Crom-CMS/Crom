<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Index\EntryIndex;
use Crom\Query\AbstractEntryQuery;
use Crom\Query\Comparator;
use Crom\Query\Fields;

/**
 * Runs entry queries in memory over Crom index records.
 */
class FileEntryQuery extends AbstractEntryQuery
{
    public function __construct(
        private readonly FileEntryRepository $repository,
        private readonly EntryIndex $index,
    ) {}

    protected function execute(): array
    {
        $records = $this->filtered();
        $orders = $this->effectiveOrders();

        usort($records, function (array $a, array $b) use ($orders) {
            foreach ($orders as [$field, $direction]) {
                $result = Comparator::compare($this->value($a, $field), $this->value($b, $field));

                if ($result !== 0) {
                    return $direction === 'desc' ? -$result : $result;
                }
            }

            return 0;
        });

        $records = array_slice($records, $this->offset ?? 0, $this->limit);

        return array_map(fn (array $record) => $this->repository->hydrate($record), $records);
    }

    protected function executeCount(): int
    {
        return count($this->filtered());
    }

    /**
     * @return array<int, array>
     */
    private function filtered(): array
    {
        $collection = $this->singleCollection();
        $records = $collection ? $this->index->records($collection) : $this->index->all();

        return array_values(array_filter($records, fn (array $record) => $this->passes($record)));
    }

    private function passes(array $record): bool
    {
        foreach ($this->wheres as $where) {
            $actual = $this->value($record, $where['field']);

            $passes = match ($where['type']) {
                'basic' => Comparator::matches($actual, $where['operator'], $where['value']),
                'in' => Comparator::in($actual, $where['value']),
                'not_in' => $actual !== null && ! is_array($actual) && ! Comparator::in($actual, $where['value']),
                'contains' => is_array($actual) ? Comparator::in($where['value'], array_values($actual)) : Comparator::matches($actual, '=', $where['value']),
                'null' => $actual === null,
                'not_null' => $actual !== null,
            };

            if (! $passes) {
                return false;
            }
        }

        return true;
    }

    private function value(array $record, string $field): mixed
    {
        return Fields::isSystem($field) ? ($record[$field] ?? null) : data_get($record['data'], $field);
    }
}
