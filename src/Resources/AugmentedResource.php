<?php

declare(strict_types=1);

namespace Crom\Resources;

use ArrayAccess;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use JsonSerializable;

/**
 * Lazy blueprint-augmented view of an Eloquent resource model for templates.
 *
 * Only id, title, url/uri, resource handle and blueprint fields are exposed —
 * never arbitrary model attributes (password, tokens, etc.).
 *
 * @implements ArrayAccess<string, mixed>
 * @implements Arrayable<string, mixed>
 */
final class AugmentedResource implements ArrayAccess, Arrayable, JsonSerializable
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        private readonly Resource $resource,
        private readonly Model $model,
    ) {}

    public function resource(): Resource
    {
        return $this->resource;
    }

    /**
     * Underlying Eloquent model — for PHP/CP use only, never dump into templates.
     */
    public function model(): Model
    {
        return $this->model;
    }

    public function id(): mixed
    {
        return $this->model->getKey();
    }

    public function title(): string
    {
        return $this->resource->titleOf($this->model);
    }

    public function url(): ?string
    {
        return $this->resource->url($this->model);
    }

    public function uri(): ?string
    {
        return $this->resource->uri($this->model);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->offsetExists($key) ? $this->offsetGet($key) : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $out = [
            'id' => $this->id(),
            'title' => $this->title(),
            'url' => $this->url(),
            'uri' => $this->uri(),
            'resource' => $this->resource->handle(),
        ];

        $titleField = $this->resource->titleField();
        if (! array_key_exists($titleField, $out)) {
            $out[$titleField] = $this->offsetExists($titleField)
                ? $this->offsetGet($titleField)
                : $this->title();
        }

        foreach ($this->resource->blueprint()->fields() as $field) {
            $out[$field->handle()] = $this->offsetGet($field->handle());
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->all();
    }

    public function jsonSerialize(): array
    {
        return $this->all();
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->resource->isExposable((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        $key = (string) $offset;

        if (! $this->resource->isExposable($key)) {
            return null;
        }

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        $value = match ($key) {
            'id' => $this->id(),
            'title' => $this->title(),
            'url' => $this->url(),
            'uri' => $this->uri(),
            'resource' => $this->resource->handle(),
            default => $this->augmentField($key),
        };

        return $this->memo[$key] = $value;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('AugmentedResource is read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('AugmentedResource is read-only.');
    }

    public function __get(string $key): mixed
    {
        return $this->offsetGet($key);
    }

    public function __isset(string $key): bool
    {
        return $this->offsetExists($key);
    }

    /**
     * Block var_export / print_r from walking Eloquent internals.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->all();
    }

    private function augmentField(string $handle): mixed
    {
        $field = $this->resource->blueprint()->field($handle);

        if ($field === null) {
            // title_field when not also a blueprint field
            return $handle === $this->resource->titleField()
                ? data_get($this->model, $handle)
                : null;
        }

        $raw = app(ResourceWriter::class)->extract($this->resource, $this->model);
        $value = data_get($raw, $handle);

        return $field->augment($value);
    }

    /**
     * @param  Collection<int, Model>  $models
     * @return Collection<int, AugmentedResource>
     */
    public static function wrapMany(Resource $resource, Collection $models): Collection
    {
        return $models->map(fn (Model $model) => new self($resource, $model))->values();
    }
}
