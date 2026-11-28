<?php

declare(strict_types=1);

namespace Crom\Content;

use Crom\Contracts\GroupRepository;

/**
 * A permission group assigned to control panel users.
 */
class Group
{
    /**
     * @param  array<int, string>  $permissions
     */
    public function __construct(
        private readonly string $handle,
        private string $title = '',
        private array $permissions = [],
    ) {}

    public static function make(string $handle, string $title = '', array $permissions = []): self
    {
        return new self($handle, $title !== '' ? $title : ucfirst(str_replace(['_', '-'], ' ', $handle)), $permissions);
    }

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return $this->title !== '' ? $this->title : ucfirst(str_replace(['_', '-'], ' ', $this->handle));
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function permissions(): array
    {
        return array_values(array_unique(array_filter(array_map('strval', $this->permissions))));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function setPermissions(array $permissions): static
    {
        $this->permissions = array_values(array_unique(array_filter(array_map(
            fn ($p) => is_string($p) ? trim($p) : '',
            $permissions,
        ))));

        return $this;
    }

    public function save(): static
    {
        app(GroupRepository::class)->save($this);

        return $this;
    }

    public function toArray(): array
    {
        return [
            'handle' => $this->handle,
            'title' => $this->title(),
            'permissions' => $this->permissions(),
        ];
    }
}
