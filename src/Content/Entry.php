<?php

declare(strict_types=1);

namespace Crom\Content;

use ArrayAccess;
use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Concerns\HasData;
use Crom\Contracts\Augmentable;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use JsonSerializable;
use Stringable;

/**
 * A piece of content belonging to a collection. Plain PHP object, storage agnostic.
 *
 * System attributes (id, slug, status, date, parent, order, blueprint) live in
 * properties; everything else (title, content, seo, custom fields) is data.
 */
class Entry implements Arrayable, ArrayAccess, Augmentable, JsonSerializable, Stringable
{
    use HasData;

    public const PUBLISHED = 'published';

    public const DRAFT = 'draft';

    public const IN_REVIEW = 'in_review';

    public const SCHEDULED = 'scheduled';

    private ?string $id = null;

    private ?string $slug = null;

    private string $status = self::DRAFT;

    private ?Carbon $date = null;

    private ?string $parent = null;

    private ?int $order = null;

    private ?string $blueprint = null;

    private string $site = 'default';

    private ?string $originId = null;

    /** @var array<int, string>|null handles explicitly stored on a localization (before inheritance) */
    private ?array $overrideHandles = null;

    private ?string $uri = null;

    private ?Carbon $updatedAt = null;

    private ?string $path = null;

    private ?Augmented $augmented = null;

    public function __construct(private string $collection) {}

    public static function make(string $collection): self
    {
        return new self($collection);
    }

    public function id(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function collectionHandle(): string
    {
        return $this->collection;
    }

    public function setCollection(string $collection): static
    {
        $this->collection = $collection;
        $this->dataChanged();

        return $this;
    }

    public function collection(): ?Collection
    {
        return app(CollectionRepository::class)->find($this->collection);
    }

    public function slug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug === null || $slug === '' ? null : Str::slug($slug);
        $this->dataChanged();

        return $this;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = match ($status) {
            self::PUBLISHED => self::PUBLISHED,
            self::IN_REVIEW => self::IN_REVIEW,
            default => self::DRAFT,
        };
        $this->dataChanged();

        return $this;
    }

    public function published(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /**
     * Status shown in the CP (Scheduled when a future publish_at is set).
     */
    public function displayStatus(): string
    {
        if ($this->publishAt()?->isFuture()) {
            return self::SCHEDULED;
        }

        return $this->status;
    }

    public function publishAt(): ?Carbon
    {
        $value = $this->get('publish_at');

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function unpublishAt(): ?Carbon
    {
        $value = $this->get('unpublish_at');

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function publish(): static
    {
        return $this->setStatus(self::PUBLISHED);
    }

    public function unpublish(): static
    {
        return $this->setStatus(self::DRAFT);
    }

    public function date(): ?Carbon
    {
        return $this->date;
    }

    public function setDate(DateTimeInterface|string|null $date): static
    {
        $this->date = match (true) {
            $date === null || $date === '' => null,
            $date instanceof DateTimeInterface => Carbon::instance($date)->setSecond(0),
            default => Carbon::parse($date)->setSecond(0),
        };
        $this->dataChanged();

        return $this;
    }

    public function hasTime(): bool
    {
        return $this->date !== null && $this->date->format('H:i') !== '00:00';
    }

    public function parent(): ?string
    {
        return $this->parent;
    }

    public function setParent(?string $parent): static
    {
        $this->parent = $parent === '' ? null : $parent;
        $this->dataChanged();

        return $this;
    }

    public function parentEntry(): ?self
    {
        return $this->parent ? app(EntryRepository::class)->find($this->parent) : null;
    }

    public function order(): ?int
    {
        return $this->order;
    }

    public function setOrder(?int $order): static
    {
        $this->order = $order;

        return $this;
    }

    public function blueprintHandle(): ?string
    {
        return $this->blueprint;
    }

    public function setBlueprint(?string $blueprint): static
    {
        $this->blueprint = $blueprint;
        $this->dataChanged();

        return $this;
    }

    public function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forEntry($this);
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
        $this->dataChanged();

        return $this;
    }

    public function isLocalization(): bool
    {
        return $this->originId !== null;
    }

    /**
     * @param  list<string>|null  $handles
     */
    public function setOverrideHandles(?array $handles): static
    {
        $this->overrideHandles = $handles;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function overrideHandles(): array
    {
        return $this->overrideHandles ?? [];
    }

    public function hasOverride(string $handle): bool
    {
        $top = explode('.', $handle, 2)[0];

        return in_array($handle, $this->overrideHandles(), true) || in_array($top, $this->overrideHandles(), true);
    }

    public function fieldIsLocalizable(string $handle): bool
    {
        if ($handle === 'title' || $handle === 'seo' || str_starts_with($handle, 'seo.')) {
            return true;
        }

        $field = $this->blueprint()->field($handle) ?? $this->blueprint()->field(explode('.', $handle, 2)[0]);

        return (bool) $field?->get('localizable');
    }

    public function fieldIsLocked(string $handle): bool
    {
        return $this->isLocalization() && ! $this->fieldIsLocalizable($handle);
    }

    public function fieldIsInherited(string $handle): bool
    {
        return $this->isLocalization() && $this->fieldIsLocalizable($handle) && ! $this->hasOverride($handle);
    }

    public function origin(): ?self
    {
        return $this->originId ? app(EntryRepository::class)->find($this->originId) : null;
    }

    /**
     * Localization of this entry (or its origin) for another site.
     */
    public function localization(string $site): ?self
    {
        $originId = $this->originId ?? $this->id;

        if (! $originId) {
            return null;
        }

        if ($this->site === $site && ! $this->originId) {
            return $this;
        }

        return app(EntryRepository::class)->query()
            ->whereSite('*')
            ->whereCollection($this->collection)
            ->where('site', $site)
            ->get()
            ->first(fn (self $e) => $e->id() === $originId || $e->originId() === $originId);
    }

    public function uri(): ?string
    {
        return $this->uri;
    }

    public function setUri(?string $uri): static
    {
        $this->uri = $uri;
        $this->dataChanged();

        return $this;
    }

    public function url(): ?string
    {
        if ($this->uri === null) {
            return null;
        }

        $site = app(\Crom\Sites\Sites::class)->find($this->site) ?? app(\Crom\Sites\Sites::class)->default();
        $prefix = $site->pathPrefix();

        if ($this->uri === '/') {
            return $prefix === '' ? '/' : $prefix.'/';
        }

        return $prefix.$this->uri;
    }

    public function absoluteUrl(): ?string
    {
        if ($this->uri === null) {
            return null;
        }

        $site = app(\Crom\Sites\Sites::class)->find($this->site) ?? app(\Crom\Sites\Sites::class)->default();

        return $site->absoluteUri($this->uri);
    }

    public function updatedAt(): ?Carbon
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeInterface|string|null $date): static
    {
        $this->updatedAt = $date === null ? null : Carbon::parse($date);

        return $this;
    }

    public function path(): ?string
    {
        return $this->path;
    }

    public function setPath(?string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function title(): string
    {
        return (string) ($this->get('title') ?? $this->slug ?? '');
    }

    public function template(): ?string
    {
        return $this->get('template') ?: null;
    }

    public function save(): static
    {
        app(EntryRepository::class)->save($this);

        return $this;
    }

    public function delete(): void
    {
        app(EntryRepository::class)->delete($this);
    }

    public function augmented(): Augmented
    {
        return $this->augmented ??= new Augmented(
            $this->data,
            $this->blueprint()->fields()->all(),
            [
                'id' => $this->id,
                'slug' => $this->slug,
                'uri' => $this->uri,
                'url' => $this->url(),
                'permalink' => fn () => $this->absoluteUrl(),
                'status' => $this->status,
                'published' => $this->published(),
                'date' => $this->date,
                'parent' => fn () => $this->parentEntry(),
                'order' => $this->order,
                'blueprint' => $this->blueprint,
                'collection' => $this->collection,
                'site' => $this->site,
                'origin' => $this->originId,
                'updated_at' => $this->updatedAt,
                'entry' => $this,
            ],
        );
    }

    /**
     * Template-ready value of a field.
     */
    public function augmentedValue(string $key): mixed
    {
        return $this->augmented()->get($key);
    }

    public function toAugmentedArray(): array
    {
        return $this->augmented()->all();
    }

    public function toArray(): array
    {
        return array_merge($this->data, [
            'id' => $this->id,
            'collection' => $this->collection,
            'site' => $this->site,
            'origin' => $this->originId,
            'slug' => $this->slug,
            'uri' => $this->uri,
            'status' => $this->status,
            'date' => $this->date?->format($this->hasTime() ? 'Y-m-d H:i' : 'Y-m-d'),
            'parent' => $this->parent,
            'order' => $this->order,
            'blueprint' => $this->blueprint,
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
        return (string) $this->url();
    }

    protected function dataChanged(): void
    {
        $this->augmented = null;
    }
}
