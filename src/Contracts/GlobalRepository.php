<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\GlobalSet;
use Illuminate\Support\Collection;

/**
 * Storage for global sets.
 */
interface GlobalRepository
{
    /**
     * @return Collection<string, GlobalSet>
     */
    public function all(): Collection;

    public function find(string $handle): ?GlobalSet;

    public function save(GlobalSet $global): GlobalSet;

    public function delete(GlobalSet $global): void;
}
