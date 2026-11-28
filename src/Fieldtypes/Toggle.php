<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * On/off switch.
 */
class Toggle extends Fieldtype
{
    protected static string $handle = 'toggle';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::boolean();
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public static function description(): string
    {
        return 'An on/off switch.';
    }

    public function defaultValue(): mixed
    {
        return false;
    }

    public function rules(): array
    {
        return ['boolean'];
    }

    public function process(mixed $value): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function preProcess(mixed $value): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function augment(mixed $value): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
