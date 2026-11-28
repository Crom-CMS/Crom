<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Term;
use Illuminate\Support\Collection;

/**
 * Storage for taxonomy terms. Both drivers implement it with identical behaviour.
 */
interface TermRepository
{
    /**
     * @return Collection<string, Term> keyed by slug, sorted by title
     */
    public function all(string $taxonomy): Collection;

    public function find(string $taxonomy, string $slug): ?Term;

    /**
     * @param  array<int, string>  $slugs
     * @return Collection<int, Term> in the order of the given slugs, missing ones skipped
     */
    public function findMany(string $taxonomy, array $slugs): Collection;

    /**
     * Save a term. A renamed term (see Term::originalSlug()) replaces its old record.
     *
     * @throws \InvalidArgumentException when another term already uses the slug
     */
    public function save(Term $term): Term;

    public function delete(Term $term): void;

    /**
     * Delete every term of a taxonomy.
     */
    public function deleteTaxonomy(string $taxonomy): void;
}
