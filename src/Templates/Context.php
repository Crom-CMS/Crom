<?php

declare(strict_types=1);

namespace Crom\Templates;

use ArrayAccess;
use Crom\Content\Augmented;

/**
 * Stack of variable scopes. Lookups search from the innermost scope outwards.
 * A scope is an array, an ArrayAccess object (Entry, Augmented, ...) or any object.
 */
final class Context
{
    /** @var array<int, mixed> */
    private array $scopes;

    public function __construct(array|object $root = [])
    {
        $this->scopes = [$root];
    }

    public function push(array|object $scope): void
    {
        $this->scopes[] = $scope;
    }

    public function pop(): void
    {
        array_pop($this->scopes);
    }

    /**
     * Set a template variable in a new innermost scope (does not mutate entries/globals).
     */
    public function assign(string $name, mixed $value): void
    {
        $this->scopes[] = [$name => $value];
    }

    public function lookup(string $name): mixed
    {
        for ($i = count($this->scopes) - 1; $i >= 0; $i--) {
            $scope = $this->scopes[$i];

            if (is_array($scope)) {
                if (array_key_exists($name, $scope)) {
                    return $scope[$name];
                }
            } elseif ($scope instanceof Augmented) {
                if ($scope->has($name)) {
                    return $scope->get($name);
                }
            } elseif ($scope instanceof ArrayAccess) {
                if ($scope->offsetExists($name)) {
                    return $scope[$name];
                }
            } elseif (isset($scope->{$name})) {
                return $scope->{$name};
            }
        }

        return null;
    }

    /**
     * Flatten all scopes into one array (outer to inner), e.g. to hand data to a Blade partial.
     */
    public function all(): array
    {
        $data = [];

        foreach ($this->scopes as $scope) {
            if (is_array($scope)) {
                $data = array_merge($data, $scope);
            } elseif ($scope instanceof Augmented) {
                $data = array_merge($data, $scope->all());
            } elseif (method_exists($scope, 'toAugmentedArray')) {
                $data = array_merge($data, $scope->toAugmentedArray());
            } elseif (method_exists($scope, 'toArray')) {
                $data = array_merge($data, (array) $scope->toArray());
            } else {
                $data = array_merge($data, get_object_vars($scope));
            }
        }

        return $data;
    }

    /**
     * A context sharing this one's scopes (pushes on the copy don't affect the original).
     */
    public function fork(): self
    {
        $copy = new self;
        $copy->scopes = $this->scopes;

        return $copy;
    }
}
