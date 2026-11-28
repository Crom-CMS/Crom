<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Simple table: first row is headers, rest are cells.
 * Stored as `{ headers: [...], rows: [[...], ...] }`.
 */
class Table extends Fieldtype
{
    protected static string $handle = 'table';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return $types->json();
    }

    public static function description(): string
    {
        return 'A simple table of text cells.';
    }

    public function configFields(): array
    {
        return [
            'max_rows' => ['type' => 'integer', 'display' => 'Maximum rows'],
            'max_columns' => ['type' => 'integer', 'display' => 'Maximum columns'],
        ];
    }

    public function defaultValue(): mixed
    {
        return ['headers' => ['', ''], 'rows' => [['', '']]];
    }

    public function rules(): array
    {
        return ['nullable', 'array'];
    }

    public function process(mixed $value): mixed
    {
        if (! is_array($value)) {
            return null;
        }

        $headers = array_values(array_map(fn ($cell) => is_scalar($cell) ? (string) $cell : '', (array) ($value['headers'] ?? [])));
        $rows = [];

        foreach ((array) ($value['rows'] ?? []) as $row) {
            $cells = array_values(array_map(fn ($cell) => is_scalar($cell) ? (string) $cell : '', (array) $row));
            if ($headers !== []) {
                $cells = array_pad(array_slice($cells, 0, count($headers)), count($headers), '');
            }
            $rows[] = $cells;
        }

        $maxCols = $this->config('max_columns');
        if ($maxCols !== null) {
            $n = max(1, (int) $maxCols);
            $headers = array_slice(array_pad($headers, $n, ''), 0, $n);
            $rows = array_map(fn ($row) => array_slice(array_pad($row, $n, ''), 0, $n), $rows);
        }

        $maxRows = $this->config('max_rows');
        if ($maxRows !== null) {
            $rows = array_slice($rows, 0, max(1, (int) $maxRows));
        }

        $empty = $headers === [] || (count(array_filter($headers, fn ($h) => $h !== '')) === 0
            && collect($rows)->flatten()->filter(fn ($c) => $c !== '')->isEmpty());

        return $empty ? null : ['headers' => $headers, 'rows' => $rows];
    }

    public function preProcess(mixed $value): mixed
    {
        if (! is_array($value) || ! isset($value['headers'])) {
            return $this->defaultValue();
        }

        return [
            'headers' => array_values(array_map('strval', (array) $value['headers'])),
            'rows' => array_values(array_map(
                fn ($row) => array_values(array_map('strval', (array) $row)),
                (array) ($value['rows'] ?? []),
            )),
        ];
    }

    public function augment(mixed $value): mixed
    {
        return is_array($value) ? $value : null;
    }

    public function preload(mixed $value): array
    {
        return $this->preProcess($value);
    }
}
