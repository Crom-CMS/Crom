<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use ArrayAccess;
use JsonSerializable;
use Stringable;

/**
 * An augmented choice ({ value, label }). Prints as its value.
 */
final class Option implements ArrayAccess, JsonSerializable, Stringable
{
    public function __construct(
        public readonly mixed $value,
        public readonly string $label,
    ) {}

    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['value', 'label'], true);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->toArray()[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}

    public function __toString(): string
    {
        return (string) $this->value;
    }
}
