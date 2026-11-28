<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Concerns\HasData;
use Crom\Contracts\Augmentable;
use Crom\Contracts\GlobalRepository;

/**
 * A named set of site-wide values (settings, seo, ...).
 */
class GlobalSet implements ArrayAccess, Augmentable
{
    use HasData;

    private ?Augmented $augmented = null;

    public function __construct(
        private readonly string $handle,
        private ?string $title = null,
        private ?string $blueprint = null,
        array $data = [],
    ) {
        $this->data = $data;
    }

    public static function make(string $handle): self
    {
        return new self($handle);
    }

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return $this->title ?: ucfirst(str_replace(['_', '-'], ' ', $this->handle));
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function blueprintHandle(): string
    {
        return $this->blueprint ?: $this->handle;
    }

    public function setBlueprint(?string $blueprint): static
    {
        $this->blueprint = $blueprint;
        $this->dataChanged();

        return $this;
    }

    public function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forGlobal($this);
    }

    public function save(): static
    {
        app(GlobalRepository::class)->save($this);

        return $this;
    }

    public function augmented(): Augmented
    {
        return $this->augmented ??= new Augmented(
            $this->data,
            $this->blueprint()->fields()->all(),
            ['handle' => $this->handle],
        );
    }

    public function augmentedValue(string $key): mixed
    {
        return $this->augmented()->get($key);
    }

    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'blueprint' => $this->blueprint,
            'data' => $this->data,
        ];
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->augmented()->has((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->augmentedValue((string) $offset);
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
        return $this->augmentedValue($key);
    }

    public function __isset(string $key): bool
    {
        return $this->augmented()->has($key);
    }

    protected function dataChanged(): void
    {
        $this->augmented = null;
    }
}
