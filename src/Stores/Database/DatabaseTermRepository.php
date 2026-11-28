<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\Term;
use Crom\Contracts\TermRepository;
use Crom\Events\TermDeleted;
use Crom\Events\TermSaved;
use Crom\Sites\Sites;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

/**
 * Terms stored in crom_terms (scoped by site when multi-site is on).
 */
class DatabaseTermRepository implements TermRepository
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    public function all(string $taxonomy): Collection
    {
        $site = app(Sites::class)->current()->handle();
        $query = $this->table()->where('taxonomy', $taxonomy);

        if (SchemaHasSite::terms($this->connection) && app(Sites::class)->enabled()) {
            $default = app(Sites::class)->default()->handle();
            $query->whereIn('site', array_unique([$site, $default]));
        }

        $rows = $query->get();
        $bySlug = [];

        foreach ($rows as $row) {
            $term = $this->hydrate($row);
            $existing = $bySlug[$term->slug()] ?? null;

            if (! $existing || $term->site() === $site) {
                $bySlug[$term->slug()] = $term;
            }
        }

        return (new Collection($bySlug))
            ->sortBy(fn (Term $term) => mb_strtolower($term->title()))
            ->keyBy(fn (Term $term) => $term->slug());
    }

    public function find(string $taxonomy, string $slug): ?Term
    {
        return $this->all($taxonomy)->get($slug);
    }

    public function findMany(string $taxonomy, array $slugs): Collection
    {
        $terms = $this->all($taxonomy);

        return (new Collection($slugs))
            ->filter(fn ($slug) => is_string($slug) && $terms->has($slug))
            ->unique()
            ->map(fn (string $slug) => $terms->get($slug))
            ->values();
    }

    public function save(Term $term): Term
    {
        $original = $term->originalSlug();
        $now = Carbon::now();
        $values = [
            'slug' => $term->slug(),
            'data' => json_encode($term->data()),
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ];

        if (SchemaHasSite::terms($this->connection)) {
            $values['site'] = $term->site();
            $values['origin_id'] = $term->originId();
        }

        if ($original !== null && $this->find($term->taxonomyHandle(), $term->slug())
            && ($this->find($term->taxonomyHandle(), $term->slug())?->site() === $term->site())) {
            throw new InvalidArgumentException(__('Another term already uses the slug :slug.', ['slug' => $term->slug()]));
        }

        $existing = $this->table()->where('taxonomy', $term->taxonomyHandle())->where('slug', $original ?? $term->slug());

        if (SchemaHasSite::terms($this->connection)) {
            $existing->where('site', $term->site());
        }

        if ($existing->exists()) {
            $existing->update($values);
        } else {
            $this->table()->insert(['taxonomy' => $term->taxonomyHandle(), 'created_at' => $values['updated_at']] + $values);
        }

        $term->setUpdatedAt($now)->markPersisted();
        Event::dispatch(new TermSaved($term));

        return $term;
    }

    public function delete(Term $term): void
    {
        $query = $this->table()->where('taxonomy', $term->taxonomyHandle())->where('slug', $term->originalSlug() ?? $term->slug());

        if (SchemaHasSite::terms($this->connection)) {
            $query->where('site', $term->site());
        }

        $query->delete();
        Event::dispatch(new TermDeleted($term));
    }

    public function deleteTaxonomy(string $taxonomy): void
    {
        $this->table()->where('taxonomy', $taxonomy)->delete();
    }

    private function hydrate(object $row): Term
    {
        return Term::make($row->taxonomy, $row->slug, json_decode((string) $row->data, true) ?: [])
            ->setSite($row->site ?? 'default')
            ->setOrigin($row->origin_id ?? null)
            ->setUpdatedAt($row->updated_at);
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_terms');
    }
}
