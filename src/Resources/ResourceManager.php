<?php

declare(strict_types=1);

namespace Crom\Resources;

use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Resolves custom resources from crom.resources config.
 */
final class ResourceManager
{
    /** @var array<string, Resource>|null */
    private ?array $cache = null;

    /**
     * @return Collection<string, Resource>
     */
    public function all(): Collection
    {
        return new Collection($this->map());
    }

    public function find(string $handle): ?Resource
    {
        return $this->map()[$handle] ?? null;
    }

    public function get(string $handle): Resource
    {
        return $this->find($handle) ?? throw new InvalidArgumentException("Unknown resource [{$handle}].");
    }

    public function has(string $handle): bool
    {
        return isset($this->map()[$handle]);
    }

    public function flush(): void
    {
        $this->cache = null;
    }

    /**
     * @return array<string, Resource>
     */
    private function map(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $resources = [];

        foreach ((array) config('crom.resources', []) as $handle => $config) {
            if (! is_string($handle) || $handle === '' || ! is_array($config)) {
                continue;
            }

            $resources[$handle] = new Resource($handle, $config);
        }

        return $this->cache = $resources;
    }
}
