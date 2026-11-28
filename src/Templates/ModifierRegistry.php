<?php

declare(strict_types=1);

namespace Crom\Templates;

use InvalidArgumentException;

/**
 * Template modifiers by name: callables `fn (mixed $value, array $arguments): mixed`.
 */
class ModifierRegistry
{
    /** @var array<string, callable> */
    private array $modifiers = [];

    public function register(string $name, callable $modifier): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid modifier name [{$name}].");
        }

        $this->modifiers[$name] = $modifier;
    }

    public function get(string $name): ?callable
    {
        return $this->modifiers[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->modifiers[$name]);
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->modifiers);
    }
}
