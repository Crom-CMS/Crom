<?php

declare(strict_types=1);

namespace Crom\Blueprints;

use Illuminate\Support\Collection;

/**
 * A named group of fields in a blueprint. The "sidebar" tab renders beside the main tabs.
 */
class Tab
{
    /**
     * @param  Collection<int, Field>  $fields
     */
    public function __construct(
        private readonly string $handle,
        private readonly string $title,
        private Collection $fields,
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return Collection<int, Field>
     */
    public function fields(): Collection
    {
        return $this->fields;
    }

    public function prepend(Field $field): void
    {
        $this->fields = $this->fields->prepend($field)->values();
    }

    public function push(Field $field): void
    {
        $this->fields = $this->fields->push($field)->values();
    }

    public function isSidebar(): bool
    {
        return $this->handle === 'sidebar';
    }
}
