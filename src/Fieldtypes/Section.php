<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * CP-only heading between fields. Not stored.
 */
class Section extends Fieldtype
{
    protected static string $handle = 'section';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::string();
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return null;
    }

    public static function description(): string
    {
        return 'A heading in the form (not saved).';
    }

    public function configFields(): array
    {
        return [
            'instructions' => ['type' => 'textarea', 'display' => 'Instructions'],
        ];
    }

    public function process(mixed $value): mixed
    {
        return null;
    }

    public function preProcess(mixed $value): mixed
    {
        return null;
    }

    public function augment(mixed $value): mixed
    {
        return null;
    }
}
