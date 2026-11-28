<?php

declare(strict_types=1);

namespace Crom\GraphQL\Types;

use Crom\Content\Asset;
use Crom\GraphQL\TypeManager;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

final class AssetType
{
    public static function make(TypeManager $types): ObjectType
    {
        /** @var ObjectType $type */
        $type = $types->remember('Asset', fn () => new ObjectType([
            'name' => 'Asset',
            'fields' => static fn () => [
                'id' => [
                    'type' => Type::nonNull(Type::string()),
                    'resolve' => fn (Asset $asset) => $asset->path(),
                ],
                'path' => [
                    'type' => Type::nonNull(Type::string()),
                    'resolve' => fn (Asset $asset) => $asset->path(),
                ],
                'url' => [
                    'type' => Type::string(),
                    'args' => [
                        'width' => Type::int(),
                        'height' => Type::int(),
                        'fit' => Type::string(),
                        'format' => Type::string(),
                    ],
                    'resolve' => function (Asset $asset, array $args) {
                        $params = array_filter([
                            'width' => $args['width'] ?? null,
                            'height' => $args['height'] ?? null,
                            'fit' => $args['fit'] ?? null,
                            'format' => $args['format'] ?? null,
                        ], fn ($v) => $v !== null && $v !== '');

                        return $params === [] ? $asset->url() : $asset->manipulate($params);
                    },
                ],
                'alt' => [
                    'type' => Type::string(),
                    'resolve' => fn (Asset $asset) => $asset->alt(),
                ],
                'title' => [
                    'type' => Type::string(),
                    'resolve' => fn (Asset $asset) => $asset->get('title'),
                ],
                'filename' => [
                    'type' => Type::string(),
                    'resolve' => fn (Asset $asset) => $asset->filename(),
                ],
                'extension' => [
                    'type' => Type::string(),
                    'resolve' => fn (Asset $asset) => $asset->extension(),
                ],
                'size' => [
                    'type' => Type::int(),
                    'resolve' => fn (Asset $asset) => $asset->get('size'),
                ],
                'is_image' => [
                    'type' => Type::boolean(),
                    'resolve' => fn (Asset $asset) => $asset->isImage(),
                ],
                'width' => [
                    'type' => Type::int(),
                    'resolve' => fn (Asset $asset) => $asset->get('width'),
                ],
                'height' => [
                    'type' => Type::int(),
                    'resolve' => fn (Asset $asset) => $asset->get('height'),
                ],
            ],
        ]));

        return $type;
    }
}
