<?php

declare(strict_types=1);

namespace Crom\Templates;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Template tags by name. A handler is a callable or an invokable class
 * receiving a TagCall.
 */
class TagRegistry
{
    /** @var array<string, callable|class-string> */
    private array $tags = [];

    public function __construct(private readonly Container $container) {}

    public function register(string $name, callable|string $handler): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid tag name [{$name}].");
        }

        $this->tags[$name] = $handler;
    }

    public function has(string $name): bool
    {
        return isset($this->tags[$name]);
    }

    public function get(string $name): callable
    {
        $handler = $this->tags[$name] ?? throw new InvalidArgumentException("Unknown tag [{$name}].");

        if (is_string($handler) && class_exists($handler)) {
            return $this->tags[$name] = $this->container->make($handler);
        }

        return $handler;
    }

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        $names = array_keys($this->tags);
        sort($names);

        return $names;
    }
}
