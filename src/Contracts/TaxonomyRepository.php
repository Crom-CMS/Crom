<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Taxonomy;
use Illuminate\Support\Collection;

/**
 * Storage for taxonomy definitions.
 */
interface TaxonomyRepository
{
    /**
     * @return Collection<string, Taxonomy>
     */
    public function all(): Collection;

    public function find(string $handle): ?Taxonomy;

    public function save(Taxonomy $taxonomy): Taxonomy;

    public function delete(Taxonomy $taxonomy): void;
}
