<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Whole number.
 */
class Integer extends Fieldtype
{
    protected static string $handle = 'integer';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::int();
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    public static function description(): string
    {
        return 'A whole number.';
    }

    public function configFields(): array
    {
        return [
            'min' => ['type' => 'integer', 'display' => 'Minimum'],
            'max' => ['type' => 'integer', 'display' => 'Maximum'],
        ];
    }

    public function rules(): array
    {
        $rules = ['integer'];

        if ($this->config('min') !== null) {
            $rules[] = 'min:'.(int) $this->config('min');
        }

        if ($this->config('max') !== null) {
            $rules[] = 'max:'.(int) $this->config('max');
        }

        return $rules;
    }

    public function process(mixed $value): mixed
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public function augment(mixed $value): mixed
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
