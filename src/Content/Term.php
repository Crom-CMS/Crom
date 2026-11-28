<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use Crom\Blueprints\Blueprint;
use Crom\Content\Concerns\HasData;
use Crom\Contracts\Augmentable;
use Crom\Contracts\EntryQuery;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use JsonSerializable;
use Stringable;

/**
 * A term of a taxonomy ("laravel" in "tags"). Its title and fields live in its data.
 */
class Term implements Arrayable, ArrayAccess, Augmentable, JsonSerializable, Stringable
{
    use HasData;

    private ?Augmented $augmented = null;

    private ?string $originalSlug = null;

    private ?Carbon $updatedAt = null;

    private string $site = 'default';

    private ?string $originId = null;

    public function __construct(
        private readonly string $taxonomy,
        private string $slug,
        array $data = [],
    ) {
        $this->data = $data;
    }

    public static function make(string $taxonomy, string $slug, array $data = []): self
    {
        return new self($taxonomy, $slug, $data);
    }

    public function taxonomyHandle(): string
    {
        return $this->taxonomy;
    }

    public function site(): string
    {
        return $this->site;
    }

    public function setSite(string $site): static
    {
        $this->site = $site === '' ? 'default' : $site;

        return $this;
    }

    public function originId(): ?string
    {
        return $this->originId;
    }

    public function setOrigin(?string $originId): static
    {
        $this->originId = $originId === '' ? null : $originId;

        return $this;
    }

    public function taxonomy(): ?Taxonomy
    {
        return app(TaxonomyRepository::class)->find($this->taxonomy);
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        if ($slug !== $this->slug) {
            $this->originalSlug ??= $this->slug;
            $this->slug = $slug;
            $this->dataChanged();
        }

        return $this;
    }

    /**
     * The slug this term was loaded with, when it has been renamed since.
     */
    public function originalSlug(): ?string
    {
        return $this->originalSlug !== $this->slug ? $this->originalSlug : null;
    }

    public function markPersisted(): static
    {
        $this->originalSlug = null;

        return $this;
    }

    public function title(): string
    {
        $title = $this->get('title');

        return is_scalar($title) && trim((string) $title) !== '' ? (string) $title : Str::headline($this->slug);
    }

    public function uri(): ?string
    {
        return $this->taxonomy()?->termUri($this->slug);
    }

    public function url(): ?string
    {
        return $this->uri();
    }

    public function absoluteUrl(): ?string
    {
        $uri = $this->uri();

        return $uri === null ? null : rtrim((string) (config('crom.site.url') ?: url('/')), '/').$uri;
    }

    public function updatedAt(): ?Carbon
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(mixed $date): static
    {
        $this->updatedAt = $date === null || $date === '' ? null : Carbon::parse($date);

        return $this;
    }

    /**
     * Published entries tagged with this term.
     */
    public function entries(): EntryQuery
    {
        $taxonomy = $this->taxonomy();
        $query = app(EntryRepository::class)->query()
            ->where('status', Entry::PUBLISHED)
            ->whereContains($taxonomy?->fieldHandle() ?? $this->taxonomy, $this->slug);

        $collections = $taxonomy?->collections() ?? [];

        return $collections === [] ? $query : $query->whereCollection($collections);
    }

    public function entriesCount(): int
    {
        return $this->entries()->count();
    }

    public function blueprint(): Blueprint
    {
        $taxonomy = $this->taxonomy() ?? Taxonomy::make($this->taxonomy);

        return $taxonomy->blueprint();
    }

    public function save(): static
    {
        app(TermRepository::class)->save($this);

        return $this;
    }

    public function delete(): void
    {
        app(TermRepository::class)->delete($this);
    }

    public function augmented(): Augmented
    {
        return $this->augmented ??= new Augmented(
            $this->data,
            $this->blueprint()->fields()->all(),
            [
                'slug' => $this->slug,
                'title' => $this->title(),
                'url' => fn () => $this->url(),
                'permalink' => fn () => $this->absoluteUrl(),
                'taxonomy' => $this->taxonomy,
                'entries_count' => fn () => $this->entriesCount(),
                'updated_at' => $this->updatedAt,
                'term' => $this,
            ],
        );
    }

    public function augmentedValue(string $key): mixed
    {
        return $this->augmented()->get($key);
    }

    public function toArray(): array
    {
        return array_merge($this->data, [
            'taxonomy' => $this->taxonomy,
            'slug' => $this->slug,
            'title' => $this->title(),
            'updated_at' => $this->updatedAt?->toIso8601String(),
        ]);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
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

    public function __toString(): string
    {
        return $this->title();
    }

    protected function dataChanged(): void
    {
        $this->augmented = null;
    }
}
