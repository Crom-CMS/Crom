<?php

declare(strict_types=1);

namespace Crom\GraphQL\Types;

use Crom\GraphQL\TypeManager;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

final class MarkdownType
{
    public static function make(TypeManager $types, string $name = 'Markdown'): ObjectType
    {
        /** @var ObjectType $type */
        $type = $types->remember($name, fn () => new ObjectType([
            'name' => $name,
            'fields' => [
                'html' => Type::string(),
                'raw' => Type::string(),
            ],
        ]));

        return $type;
    }
}
