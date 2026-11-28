<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Blueprints\Field;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Illuminate\Support\Collection;

/**
 * Build GraphQL object fields from nested blueprint fields (group / grid / replicator sets).
 */
final class NestedFieldTypes
{
    /**
     * @param  Collection<int, Field>|iterable<Field>  $fields
     * @return array<string, array{type: Type, resolve: callable}>
     */
    public static function fields(TypeManager $types, string $prefix, iterable $fields): array
    {
        $out = [];

        foreach ($fields as $field) {
            if (! $field instanceof Field) {
                continue;
            }
            $handle = $field->handle();
            // Nested GraphQL fields: use the last segment for dotted handles.
            $name = TypeManager::fieldName(str_contains($handle, '.') ? str_replace('.', '_', $handle) : $handle);
            $fieldtype = $field->fieldtype();
            $childPrefix = $prefix.'_'.TypeManager::safeName($name);

            $out[$name] = [
                'type' => $fieldtype->graphqlType($types, $childPrefix),
                'resolve' => function ($root) use ($field, $fieldtype, $handle) {
                    $stored = is_array($root) ? data_get($root, $handle) : null;

                    return $fieldtype->resolveGraphql($stored);
                },
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Field>|iterable<Field>  $fields
     */
    public static function object(TypeManager $types, string $name, iterable $fields, array $extra = []): ObjectType
    {
        /** @var ObjectType $type */
        $type = $types->remember($name, fn () => new ObjectType([
            'name' => $name,
            'fields' => fn () => array_merge($extra, self::fields($types, $name, $fields)),
        ]));

        return $type;
    }
}
