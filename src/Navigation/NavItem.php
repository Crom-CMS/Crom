<?php

declare(strict_types=1);

namespace Crom\Navigation;

use ArrayAccess;
use Crom\Content\Entry;
use Crom\Content\Term;
use Illuminate\Support\Collection;

/**
 * One link of a navigation tree: an entry, a term, a URL or a plain heading.
 * Unknown keys fall through to the menu item's own keys, then to the entry's or term's fields.
 *
 * @implements ArrayAccess<string, mixed>
 */
class NavItem implements ArrayAccess
{
    /**
     * @param  Collection<int, NavItem>  $children
     * @param  array<string, mixed>  $data  extra keys of a menu item
     */
    public function __construct(
        public readonly ?Entry $entry,
        public readonly int $depth,
        public readonly bool $isCurrent,
        public readonly bool $isActive,
        public readonly Collection $children,
        public readonly ?Term $term = null,
        private readonly ?string $title = null,
        private readonly ?string $url = null,
        private readonly array $data = [],
    ) {}

    public function title(): string
    {
        return $this->title ?? $this->entry?->title() ?? $this->term?->title() ?? (string) $this->url;
    }

    public function url(): ?string
    {
        return $this->url ?? $this->entry?->url() ?? $this->term?->url();
    }

    public function type(): string
    {
        return match (true) {
            $this->entry !== null => 'entry',
            $this->term !== null => 'term',
            $this->url !== null => 'url',
            default => 'text',
        };
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return match ($key) {
            'title' => $this->title(),
            'url' => $this->url(),
            'type' => $this->type(),
            'depth' => $this->depth,
            'is_current' => $this->isCurrent,
            'is_active', 'is_parent' => $this->isActive,
            'is_external' => $this->type() === 'url' && preg_match('#^(https?:)?//#i', (string) $this->url) === 1,
            'children' => $this->children,
            'has_children' => $this->children->isNotEmpty(),
            'entry' => $this->entry,
            'term' => $this->term,
            default => $this->data[$key] ?? $this->entry?->augmentedValue($key) ?? $this->term?->augmentedValue($key) ?? $default,
        };
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->get((string) $offset) !== null;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}

    public function __get(string $key): mixed
    {
        return $this->get($key);
    }

    public function __isset(string $key): bool
    {
        return $this->offsetExists($key);
    }
}
