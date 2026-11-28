<?php

declare(strict_types=1);

namespace Crom\Navigation;

use Crom\Contracts\MenuRepository;

/**
 * A hand-built navigation menu, stored as content/navigation/{handle}.yaml.
 *
 * Each tree item links to an entry (`entry: id`), a term (`term: taxonomy::slug`),
 * a URL (`url: ...`) or nothing (a heading with a `title`). Items may override the
 * `title`, hold `children` and any extra keys, which templates can read.
 */
class Menu
{
    public const TERM_SEPARATOR = '::';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $handle,
        private array $config = [],
    ) {
        $this->config['tree'] = self::normalizeTree((array) ($config['tree'] ?? []));
    }

    public static function make(string $handle, array $config = []): self
    {
        return new self($handle, $config);
    }

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return (string) ($this->config['title'] ?? ucfirst(str_replace(['_', '-'], ' ', $this->handle)));
    }

    public function maxDepth(): ?int
    {
        $depth = $this->config['max_depth'] ?? null;

        return is_numeric($depth) && (int) $depth > 0 ? (int) $depth : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function tree(): array
    {
        return $this->config['tree'];
    }

    public function setTree(array $tree): static
    {
        $this->config['tree'] = self::normalizeTree($tree);

        return $this;
    }

    public function set(string $key, mixed $value): static
    {
        $key === 'tree' ? $this->setTree((array) $value) : $this->config[$key] = $value;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    public function itemCount(): int
    {
        $count = function (array $items) use (&$count): int {
            return array_sum(array_map(fn (array $item) => 1 + $count($item['children'] ?? []), $items));
        };

        return $count($this->tree());
    }

    public function save(): static
    {
        app(MenuRepository::class)->save($this);

        return $this;
    }

    public function delete(): void
    {
        app(MenuRepository::class)->delete($this);
    }

    /**
     * Keeps items that link somewhere or have a title; drops empty values and children lists.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeTree(array $items): array
    {
        $tree = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $children = self::normalizeTree((array) ($item['children'] ?? []));
            unset($item['children']);
            $item = array_filter($item, fn ($value) => $value !== null && $value !== '' && $value !== []);

            if (! isset($item['entry']) && ! isset($item['term']) && ! isset($item['url']) && ! isset($item['title'])) {
                continue;
            }

            if ($children !== []) {
                $item['children'] = $children;
            }

            $tree[] = $item;
        }

        return $tree;
    }
}
