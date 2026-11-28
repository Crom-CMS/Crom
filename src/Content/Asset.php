<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use Crom\Content\Concerns\HasData;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\Augmentable;
use Crom\Imaging\ImageGenerator;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Stringable;

/**
 * A file on the assets disk with its sidecar metadata (alt, title, dimensions, ...).
 */
class Asset implements Arrayable, ArrayAccess, Augmentable, JsonSerializable, Stringable
{
    use HasData;

    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp'];

    public function __construct(
        private readonly string $path,
        private readonly string $url,
        array $meta = [],
    ) {
        $this->data = $meta;
    }

    /** Path relative to the assets root (e.g. "blog/photo.jpg"). */
    public function path(): string
    {
        return $this->path;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function filename(): string
    {
        return basename($this->path);
    }

    public function folder(): string
    {
        $folder = dirname($this->path);

        return $folder === '.' ? '' : $folder;
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function isImage(): bool
    {
        return in_array($this->extension(), self::IMAGE_EXTENSIONS, true);
    }

    public function alt(): ?string
    {
        return $this->get('alt');
    }

    /**
     * URL of a transformed version (width/height/fit/format). Empty params → original URL.
     *
     * @param  array<string, mixed>  $params
     */
    public function manipulate(array $params = []): string
    {
        return app(ImageGenerator::class)->url($this, $params);
    }

    /**
     * @param  array<int, int>  $widths
     * @param  array<string, mixed>  $params
     */
    public function srcset(array $widths, array $params = []): string
    {
        return app(ImageGenerator::class)->srcset($this, $widths, $params);
    }

    public function save(): static
    {
        app(AssetRepository::class)->save($this);

        return $this;
    }

    public function augmented(): Augmented
    {
        return new Augmented($this->data, [], $this->toArray());
    }

    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'path' => $this->path,
            'filename' => $this->filename(),
            'folder' => $this->folder(),
            'alt' => $this->get('alt'),
            'title' => $this->get('title'),
            'width' => $this->get('width'),
            'height' => $this->get('height'),
            'mime' => $this->get('mime'),
            'size' => $this->get('size'),
            'extension' => $this->extension(),
            'is_image' => $this->isImage(),
            'focus_x' => $this->get('focus_x'),
            'focus_y' => $this->get('focus_y'),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists((string) $offset, $this->toArray()) || $this->has((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->toArray()[(string) $offset] ?? $this->get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->set((string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->remove((string) $offset);
    }

    public function __get(string $key): mixed
    {
        return $this->offsetGet($key);
    }

    public function __isset(string $key): bool
    {
        return $this->offsetExists($key);
    }

    public function __toString(): string
    {
        return $this->url;
    }
}
