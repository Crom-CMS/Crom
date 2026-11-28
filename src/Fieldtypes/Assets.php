<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;

/**
 * One or more files from the asset library. Stored as path(s), augmented to Asset objects.
 */
class Assets extends Fieldtype
{
    protected static string $handle = 'assets';

    public function __construct(private readonly AssetRepository $assets) {}

    public static function description(): string
    {
        return 'Images and files from the asset library.';
    }

    public function configFields(): array
    {
        return [
            'max_files' => ['type' => 'integer', 'display' => 'Maximum files', 'instructions' => '1 stores a single file instead of a list.'],
            'folder' => ['type' => 'text', 'display' => 'Start folder', 'instructions' => 'Folder the picker opens in.'],
        ];
    }

    public function maxFiles(): ?int
    {
        $max = $this->config('max_files');

        return $max === null ? null : max(1, (int) $max);
    }

    public function single(): bool
    {
        return $this->maxFiles() === 1;
    }

    public function rules(): array
    {
        return $this->maxFiles() && ! $this->single() ? ['array', 'max:'.$this->maxFiles()] : [];
    }

    public function process(mixed $value): mixed
    {
        $paths = array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));

        if ($this->maxFiles()) {
            $paths = array_slice($paths, 0, $this->maxFiles());
        }

        return $this->single() ? ($paths[0] ?? null) : $paths;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));
    }

    public function augment(mixed $value): mixed
    {
        $assets = array_values(array_filter(array_map(
            fn ($path) => is_string($path) ? $this->assets->find($path) : null,
            (array) $value,
        )));

        return $this->single() ? ($assets[0] ?? null) : $assets;
    }

    public function toApi(mixed $value): mixed
    {
        $augmented = $this->augment($value);

        if ($augmented === null) {
            return null;
        }

        if ($augmented instanceof Asset) {
            return \Crom\Api\JsonSafe::asset($augmented);
        }

        return array_map(fn (Asset $asset) => \Crom\Api\JsonSafe::asset($asset), (array) $augmented);
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $asset = \Crom\GraphQL\Types\AssetType::make($types);

        return $this->single() ? $asset : \GraphQL\Type\Definition\Type::listOf($asset);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $augmented = $this->augment($value);

        if ($augmented === null) {
            return null;
        }

        if ($augmented instanceof Asset) {
            return $augmented;
        }

        return array_values(array_filter((array) $augmented, fn ($a) => $a instanceof Asset));
    }

    public function preload(mixed $value): array
    {
        return array_map(fn (Asset $asset) => [
            'path' => $asset->path(),
            'url' => $asset->url(),
            'filename' => $asset->filename(),
            'is_image' => $asset->isImage(),
        ], array_values(array_filter(array_map(
            fn ($path) => is_string($path) ? $this->assets->find($path) : null,
            (array) $this->preProcess($value),
        ))));
    }
}
