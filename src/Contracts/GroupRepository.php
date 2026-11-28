<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Group;
use Illuminate\Support\Collection;

interface GroupRepository
{
    /**
     * @return Collection<int, Group>
     */
    public function all(): Collection;

    public function find(string $handle): ?Group;

    public function save(Group $group): Group;

    public function delete(Group $group): void;
}
