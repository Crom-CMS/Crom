<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Collection as ContentCollection;
use Illuminate\Support\Collection;

/**
 * Storage for collection definitions.
 */
interface CollectionRepository
{
    /**
     * @return Collection<string, ContentCollection>
     */
    public function all(): Collection;

    public function find(string $handle): ?ContentCollection;

    public function save(ContentCollection $collection): ContentCollection;

    public function delete(ContentCollection $collection): void;
}
