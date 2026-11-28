<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasNestedFields;
use Illuminate\Support\Collection;

/**
 * Repeatable rows of the same nested fields.
 */
class Grid extends Fieldtype
{
    use HasNestedFields;

    protected static string $handle = 'grid';

    public static function description(): string
    {
        return 'A table of repeatable field rows.';
    }

    public function configFields(): array
    {
        return [
            'fields' => [
                'type' => 'textarea',
                'display' => 'Row fields (YAML)',
                'instructions' => "Fields for each row, e.g.\n- handle: label\n  field:\n    type: text",
            ],
            'max_rows' => ['type' => 'integer', 'display' => 'Maximum rows'],
            'min_rows' => ['type' => 'integer', 'display' => 'Minimum rows'],
            'add_row' => ['type' => 'text', 'display' => 'Add button label'],
        ];
    }

    /**
     * @return Collection<int, \Crom\Blueprints\Field>
     */
    public function fields(): Collection
    {
        return $this->nestedFields($this->config('fields', []));
    }

    public function maxRows(): ?int
    {
        $max = $this->config('max_rows');

        return $max === null ? null : max(1, (int) $max);
    }

    public function emptyRow(): array
    {
        $row = [];
        foreach ($this->fields() as $field) {
            data_set($row, $field->handle(), $field->preProcess($field->defaultValue()));
        }

        return $row;
    }

    public function defaultValue(): mixed
    {
        $min = max(0, (int) ($this->config('min_rows') ?? 0));

        return $min > 0 ? array_fill(0, $min, $this->emptyRow()) : [];
    }

    public function rules(): array
    {
        $rules = ['nullable', 'array'];
        if ($this->maxRows() !== null) {
            $rules[] = 'max:'.$this->maxRows();
        }
        if ($this->config('min_rows') !== null) {
            $rules[] = 'min:'.max(0, (int) $this->config('min_rows'));
        }

        return $rules;
    }

    public function process(mixed $value): mixed
    {
        $rows = [];
        $fields = $this->fields();

        foreach (array_values((array) $value) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rows[] = $this->processNested($fields, $row);
        }

        if ($this->maxRows() !== null) {
            $rows = array_slice($rows, 0, $this->maxRows());
        }

        return $rows === [] ? null : $rows;
    }

    public function preProcess(mixed $value): mixed
    {
        $fields = $this->fields();
        $rows = [];

        foreach (array_values((array) $value) as $row) {
            $rows[] = $this->preProcessNested($fields, is_array($row) ? $row : []);
        }

        $min = max(0, (int) ($this->config('min_rows') ?? 0));
        while (count($rows) < $min) {
            $rows[] = $this->emptyRow();
        }

        return $rows;
    }

    public function augment(mixed $value): mixed
    {
        $fields = $this->fields();

        return collect((array) $value)
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => $this->augmentNested($fields, $row))
            ->values()
            ->all();
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $row = \Crom\GraphQL\NestedFieldTypes::object($types, $typeNamePrefix.'_Row', $this->fields());

        return \GraphQL\Type\Definition\Type::listOf($row);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $fields = $this->fields();
        $rows = [];

        foreach (array_values((array) $value) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $resolved = [];
            foreach ($fields as $field) {
                $handle = $field->handle();
                $resolved[$handle] = $field->fieldtype()->resolveGraphql(data_get($row, $handle));
                if (str_contains($handle, '.')) {
                    $resolved[str_replace('.', '_', $handle)] = $resolved[$handle];
                }
            }
            $rows[] = $resolved;
        }

        return $rows;
    }
}
