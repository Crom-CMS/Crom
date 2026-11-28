<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\User;
use Illuminate\Support\Collection;

/**
 * Storage for control panel users.
 */
interface UserRepository
{
    /**
     * @return Collection<int, User>
     */
    public function all(): Collection;

    public function find(string $id): ?User;

    public function findByEmail(string $email): ?User;

    public function count(): int;

    public function save(User $user): User;

    public function delete(User $user): void;
}
