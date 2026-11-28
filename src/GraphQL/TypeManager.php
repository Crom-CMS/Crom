<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\UnionType;
use Illuminate\Support\Str;

/**
 * Registry of named GraphQL types built during schema generation.
 */
final class TypeManager
{
    /** @var array<string, Type> */
    private array $types = [];

    private ?JsonScalar $json = null;

    public function get(string $name): ?Type
    {
        return $this->types[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    public function put(string $name, Type $type): Type
    {
        return $this->types[$name] = $type;
    }

    /**
     * @param  callable(): Type  $factory
     */
    public function remember(string $name, callable $factory): Type
    {
        if (! isset($this->types[$name])) {
            $this->types[$name] = $factory();
        }

        return $this->types[$name];
    }

    public function json(): JsonScalar
    {
        if ($this->json === null) {
            $this->json = new JsonScalar;
            $this->types['JSON'] = $this->json;
        }

        return $this->json;
    }

    /**
     * @return array<string, Type>
     */
    public function all(): array
    {
        return $this->types;
    }

    public static function safeName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9_]/', '_', $name) ?? $name;
        $name = preg_replace('/_+/', '_', $name) ?? $name;
        $name = trim($name, '_');

        if ($name === '' || preg_match('/^[0-9]/', $name)) {
            $name = 'T_'.$name;
        }

        return $name;
    }

    public static function entryTypeName(string $collection, string $blueprint): string
    {
        return 'Entry_'.Str::studly($collection).'_'.Str::studly($blueprint);
    }

    public static function termTypeName(string $taxonomy): string
    {
        return 'Term_'.Str::studly($taxonomy);
    }

    public static function globalTypeName(string $handle): string
    {
        return 'GlobalSet_'.Str::studly($handle);
    }

    public static function fieldName(string $handle): string
    {
        // GraphQL field names: dots become nesting elsewhere; for flat names use underscore.
        return self::safeName(str_replace('.', '_', $handle));
    }

    /**
     * @param  array<string, ObjectType>  $types
     */
    public function union(string $name, array $types, ?callable $resolveType = null): UnionType
    {
        /** @var UnionType $union */
        $union = $this->remember($name, fn () => new UnionType([
            'name' => $name,
            'types' => array_values($types),
            'resolveType' => $resolveType ?? function ($value) use ($types) {
                $type = is_array($value) ? (string) ($value['type'] ?? '') : '';
                $key = self::safeName($type);

                return $types[$key] ?? $types[$type] ?? reset($types) ?: null;
            },
        ]));

        return $union;
    }
}
