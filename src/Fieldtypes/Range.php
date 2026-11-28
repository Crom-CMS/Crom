<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Numeric range / slider.
 */
class Range extends Fieldtype
{
    protected static string $handle = 'range';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::float();
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    public static function description(): string
    {
        return 'A number on a slider.';
    }

    public function configFields(): array
    {
        return [
            'min' => ['type' => 'integer', 'display' => 'Minimum'],
            'max' => ['type' => 'integer', 'display' => 'Maximum'],
            'step' => ['type' => 'integer', 'display' => 'Step'],
        ];
    }

    public function rules(): array
    {
        $rules = ['nullable', 'numeric'];
        if ($this->config('min') !== null) $rules[] = 'min:'.(float) $this->config('min');
        if ($this->config('max') !== null) $rules[] = 'max:'.(float) $this->config('max');
        return $rules;
    }

    public function defaultValue(): mixed
    {
        return $this->config('default', $this->config('min', 0));
    }

    public function process(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : 0 + $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return $value === null || $value === '' ? (0 + $this->defaultValue()) : 0 + $value;
    }
}
