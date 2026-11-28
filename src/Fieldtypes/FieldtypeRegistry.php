<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use InvalidArgumentException;

/**
 * Keeps track of available fieldtypes. Unknown types fall back to "text".
 */
class FieldtypeRegistry
{
    /** @var array<string, class-string<Fieldtype>> */
    private array $types = [];

    /**
     * @param  class-string<Fieldtype>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, Fieldtype::class)) {
            throw new InvalidArgumentException("[{$class}] must extend ".Fieldtype::class.'.');
        }

        $this->types[$class::typeHandle()] = $class;
    }

    public function has(string $handle): bool
    {
        return isset($this->types[$handle]);
    }

    public function make(string $handle): Fieldtype
    {
        $class = $this->types[$handle] ?? $this->types['text'] ?? Text::class;

        return app($class);
    }

    /**
     * @return array<string, class-string<Fieldtype>>
     */
    public function all(): array
    {
        return $this->types;
    }
}
