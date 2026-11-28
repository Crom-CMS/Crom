<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Ordered list of strings.
 */
class ListField extends Fieldtype
{
    protected static string $handle = 'list';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::listOf(\GraphQL\Type\Definition\Type::string());
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return array_values(array_map('strval', array_filter((array) $value, fn ($v) => $v !== null && $v !== '')));
    }

    public static function title(): string
    {
        return 'List';
    }

    public static function description(): string
    {
        return 'An ordered list of short strings.';
    }

    public function configFields(): array
    {
        return [
            'max_items' => ['type' => 'integer', 'display' => 'Maximum items'],
        ];
    }

    public function defaultValue(): mixed
    {
        return [];
    }

    public function rules(): array
    {
        $rules = ['nullable', 'array'];
        if ($this->config('max_items') !== null) {
            $rules[] = 'max:'.max(1, (int) $this->config('max_items'));
        }

        return $rules;
    }

    public function process(mixed $value): mixed
    {
        $items = array_values(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : (is_scalar($item) ? trim((string) $item) : ''), (array) $value),
            fn (string $item) => $item !== '',
        ));

        if ($this->config('max_items') !== null) {
            $items = array_slice($items, 0, max(1, (int) $this->config('max_items')));
        }

        return $items === [] ? null : $items;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_map('strval', (array) $value));
    }

    public function augment(mixed $value): mixed
    {
        return array_values(array_map('strval', (array) $value));
    }

    public function preload(mixed $value): array
    {
        return ['items' => $this->preProcess($value)];
    }
}
