<?php

declare(strict_types=1);

namespace Crom\Content;

use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryQuery;
use Crom\Contracts\EntryRepository;

/**
 * A collection definition (blog, pages, ...). Loaded from content/collections/{handle}.yaml.
 */
class Collection
{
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
     * Route pattern, optionally per site: `route: { en: '/team/{slug}', fr: '/equipe/{slug}' }`.
     * Sites missing from the map use the default site's pattern.
     */
    public function route(?string $site = null): ?string
    {
        $route = $this->config['route'] ?? null;

        if (is_array($route)) {
            $route = array_filter($route, fn ($pattern) => is_string($pattern) && $pattern !== '');
            $default = app(\Crom\Sites\Sites::class)->default()->handle();
            $route = $route[$site ?? $default] ?? $route[$default] ?? reset($route);
        }

        return is_string($route) && $route !== '' ? $route : null;
    }

    /**
     * Asset field shown beside entry titles in the CP list: `listing: { thumbnail: photo }`.
     */
    public function listingThumbnail(): ?string
    {
        $field = is_array($this->config['listing'] ?? null) ? ($this->config['listing']['thumbnail'] ?? null) : null;

        return is_string($field) && $field !== '' ? $field : null;
    }

    /**
     * "circle" or "square" (rounded corners): `listing: { thumbnail_shape: circle }`.
     */
    public function listingThumbnailShape(): string
    {
        $shape = is_array($this->config['listing'] ?? null) ? ($this->config['listing']['thumbnail_shape'] ?? null) : null;

        return $shape === 'circle' ? 'circle' : 'square';
    }

    public function routable(): bool
    {
        return $this->route() !== null;
    }

    public function dated(): bool
    {
        return (bool) ($this->config['dated'] ?? false);
    }

    public function structured(): bool
    {
        return (bool) ($this->config['structured'] ?? false);
    }

    /**
     * Site handles this collection is available on (empty = every configured site).
     *
     * @return list<string>
     */
    public function sites(): array
    {
        $sites = $this->config['sites'] ?? null;

        if (! is_array($sites) || $sites === []) {
            return app(\Crom\Sites\Sites::class)->all()->keys()->values()->all();
        }

        return array_values(array_map('strval', $sites));
    }

    public function propagate(): bool
    {
        return (bool) ($this->config['propagate'] ?? false);
    }

    /**
     * Per-collection revisions toggle (global crom.revisions.enabled must also be on).
     */
    public function revisionsEnabled(): bool
    {
        if (array_key_exists('revisions', $this->config)) {
            return (bool) $this->config['revisions'];
        }

        return true;
    }

    /**
     * Optional workflow handle (e.g. "review": draft → in_review → published).
     */
    public function workflow(): ?string
    {
        $workflow = $this->config['workflow'] ?? null;

        return is_string($workflow) && $workflow !== '' ? $workflow : null;
    }

    public function usesReviewWorkflow(): bool
    {
        return $this->workflow() === 'review';
    }

    /**
     * @return array{0: string, 1: string} [field, direction]
     */
    public function sort(): array
    {
        $sort = $this->config['sort'] ?? null;

        if (! is_string($sort) || $sort === '') {
            return match (true) {
                $this->structured() => ['order', 'asc'],
                $this->dated() => ['date', 'desc'],
                default => ['title', 'asc'],
            };
        }

        [$field, $direction] = array_pad(explode(':', $sort, 2), 2, 'asc');

        return [$field, strtolower($direction) === 'desc' ? 'desc' : 'asc'];
    }

    /**
     * @return array<int, string>
     */
    public function blueprintHandles(): array
    {
        $handles = (array) ($this->config['blueprints'] ?? []);

        return $handles === [] ? [str($this->handle)->singular()->toString()] : array_values($handles);
    }

    public function defaultBlueprint(): string
    {
        return $this->blueprintHandles()[0];
    }

    public function template(): ?string
    {
        return $this->config['template'] ?? null;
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

    public function entries(): EntryQuery
    {
        return app(EntryRepository::class)->query()->whereCollection($this->handle);
    }

    public function save(): static
    {
        app(CollectionRepository::class)->save($this);

        return $this;
    }

    public function toArray(): array
    {
        return ['handle' => $this->handle, 'title' => $this->title()] + $this->config;
    }
}
