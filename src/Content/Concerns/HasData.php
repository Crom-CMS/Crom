<?php

declare(strict_types=1);

namespace Crom\Content\Concerns;

use Illuminate\Support\Arr;

/**
 * Key/value data storage shared by content models. Keys may be dotted paths.
 */
trait HasData
{
    protected array $data = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->data, $key, $default);
    }

    public function set(string $key, mixed $value): static
    {
        Arr::set($this->data, $key, $value);
        $this->dataChanged();

        return $this;
    }

    public function has(string $key): bool
    {
        return Arr::has($this->data, $key);
    }

    public function remove(string $key): static
    {
        Arr::forget($this->data, $key);
        $this->dataChanged();

        return $this;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function setData(array $data): static
    {
        $this->data = $data;
        $this->dataChanged();

        return $this;
    }

    public function merge(array $data): static
    {
        $this->data = array_replace($this->data, $data);
        $this->dataChanged();

        return $this;
    }

    protected function dataChanged(): void {}
}
