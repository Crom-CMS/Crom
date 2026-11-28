<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Fieldtypes\Terms;
use Illuminate\Support\Collection as LaravelCollection;

/**
 * A taxonomy definition (tags, categories, ...). Loaded from content/taxonomies/{handle}.yaml.
 *
 * Entries are linked to terms through a "terms" field (see fieldHandle()).
 */
class Taxonomy implements ArrayAccess
{
    public const SLUG_PLACEHOLDER = '{slug}';

    public const DEFAULT_TEMPLATE = 'taxonomy';

    public function __construct(
        private readonly string $handle,
        private array $config = [],
    ) {}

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

    /**
     * URL pattern of term pages, e.g. "/blog/tags/{slug}", or null when terms have no pages.
     */
    public function route(): ?string
    {
        $route = $this->config['route'] ?? null;

        return is_string($route) && str_contains($route, self::SLUG_PLACEHOLDER) ? '/'.trim($route, '/') : null;
    }

    public function routable(): bool
    {
        return $this->route() !== null;
    }

    public function termUri(string $slug): ?string
    {
        return $this->routable() ? str_replace(self::SLUG_PLACEHOLDER, $slug, (string) $this->route()) : null;
    }

    /**
     * The term slug a URI points to, or null when it doesn't match the route.
     */
    public function matchUri(string $uri): ?string
    {
        if (! $this->routable()) {
            return null;
        }

        [$before, $after] = explode(self::SLUG_PLACEHOLDER, (string) $this->route(), 2);
        $pattern = '#^'.preg_quote($before, '#').'([a-z0-9][a-z0-9_-]*)'.preg_quote($after, '#').'$#';

        return preg_match($pattern, '/'.trim($uri, '/'), $matches) ? $matches[1] : null;
    }

    /**
     * Collections whose entries are tagged with this taxonomy (all collections when empty).
     *
     * @return array<int, string>
     */
    public function collections(): array
    {
        return array_values(array_filter((array) ($this->config['collections'] ?? []), 'is_string'));
    }

    /**
     * Handle of the entry field holding this taxonomy's terms: the first "terms" field
     * pointing at it in the taxonomy's collections, or the taxonomy handle.
     */
    public function fieldHandle(): string
    {
        $collections = app(CollectionRepository::class)->all();

        if ($this->collections() !== []) {
            $collections = $collections->only($this->collections());
        }

        $blueprints = app(BlueprintRepository::class);

        foreach ($collections as $collection) {
            foreach ($blueprints->forCollectionAll($collection) as $blueprint) {
                foreach ($blueprint->fields() as $field) {
                    if ($field->type() === 'terms' && $field->fieldtype() instanceof Terms && $field->fieldtype()->taxonomyHandle() === $this->handle) {
                        return $field->handle();
                    }
                }
            }
        }

        return $this->handle;
    }

    /**
     * Number of published entries per term slug, counted with a single query.
     *
     * @param  array<int, string>|null  $collections  restrict to these collections
     * @return array<string, int>
     */
    public function termCounts(?array $collections = null): array
    {
        $collections ??= $this->collections();
        $field = $this->fieldHandle();
        $query = app(EntryRepository::class)->query()->where('status', Entry::PUBLISHED)->whereNotNull($field);

        if ($collections !== []) {
            $query->whereCollection($collections);
        }

        $counts = [];

        foreach ($query->get() as $entry) {
            foreach (array_unique(array_filter((array) $entry->get($field), 'is_string')) as $slug) {
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
            }
        }

        return $counts;
    }

    public function template(): string
    {
        $template = $this->config['template'] ?? null;

        return is_string($template) && $template !== '' ? $template : self::DEFAULT_TEMPLATE;
    }

    public function layout(): string|false
    {
        $layout = $this->config['layout'] ?? 'layout';

        return $layout === false ? false : (string) ($layout ?: 'layout');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    public function set(string $key, mixed $value): static
    {
        data_set($this->config, $key, $value);

        return $this;
    }

    public function config(): array
    {
        return $this->config;
    }

    public function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forTaxonomy($this);
    }

    /**
     * @return LaravelCollection<string, Term> keyed by slug, sorted by title
     */
    public function terms(): LaravelCollection
    {
        return app(TermRepository::class)->all($this->handle);
    }

    public function term(string $slug): ?Term
    {
        return app(TermRepository::class)->find($this->handle, $slug);
    }

    public function save(): static
    {
        app(TaxonomyRepository::class)->save($this);

        return $this;
    }

    public function toArray(): array
    {
        return ['handle' => $this->handle, 'title' => $this->title()] + $this->config;
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists((string) $offset, $this->toArray());
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->toArray()[(string) $offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->set((string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->config[(string) $offset]);
    }

    public function __get(string $key): mixed
    {
        return $this->offsetGet($key);
    }

    public function __isset(string $key): bool
    {
        return $this->offsetExists($key);
    }
}
