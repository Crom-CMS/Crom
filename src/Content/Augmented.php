<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use ArrayIterator;
use Closure;
use Crom\Blueprints\Field;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Lazily computed, memoised template values for a piece of content.
 *
 * Raw data is passed through each blueprint field's fieldtype on first access.
 * Fields with dotted handles (seo.title) are grouped under their top-level key.
 */
class Augmented implements Arrayable, ArrayAccess, IteratorAggregate, JsonSerializable
{
    /** @var array<string, array<int, Field>> */
    private array $fieldsByKey = [];

    private array $resolved = [];

    /**
     * @param  array<int, Field>  $fields
     * @param  array<string, mixed>  $system  values or closures that take precedence over data
     */
    public function __construct(
        private readonly array $data,
        array $fields = [],
        private readonly array $system = [],
    ) {
        foreach ($fields as $field) {
            $this->fieldsByKey[explode('.', $field->handle())[0]][] = $field;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (str_contains($key, '.')) {
            [$first, $rest] = explode('.', $key, 2);

            return data_get($this->get($first), $rest, $default);
        }

        if (! array_key_exists($key, $this->resolved)) {
            if (! $this->has($key)) {
                return $default;
            }

            $this->resolved[$key] = $this->resolve($key);
        }

        return $this->resolved[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->system)
            || array_key_exists($key, $this->data)
            || isset($this->fieldsByKey[$key]);
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_values(array_unique(array_merge(
            array_keys($this->data),
            array_keys($this->fieldsByKey),
            array_keys($this->system),
        )));
    }

    public function all(): array
    {
        $values = [];

        foreach ($this->keys() as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function toArray(): array
    {
        return $this->all();
    }

    public function jsonSerialize(): array
    {
        return $this->all();
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->all());
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->has((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->resolved[(string) $offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->resolved[(string) $offset]);
    }

    public function __get(string $key): mixed
    {
        return $this->get($key);
    }

    public function __isset(string $key): bool
    {
        return $this->has($key);
    }

    private function resolve(string $key): mixed
    {
        if (array_key_exists($key, $this->system)) {
            $value = $this->system[$key];

            return $value instanceof Closure ? $value() : $value;
        }

        $raw = $this->data[$key] ?? null;

        if (! isset($this->fieldsByKey[$key])) {
            return $raw;
        }

        $value = is_array($raw) ? $raw : [];

        foreach ($this->fieldsByKey[$key] as $field) {
            if ($field->handle() === $key) {
                return $field->augment($raw);
            }

            $path = substr($field->handle(), strlen($key) + 1);
            data_set($value, $path, $field->augment(data_get($raw, $path)));
        }

        return $value;
    }
}
