<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Content\User;
use Crom\Contracts\UserRepository;
use Crom\Events\UserDeleted;
use Crom\Events\UserSaved;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Users stored in the crom_users table.
 */
class DatabaseUserRepository implements UserRepository
{
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly Dispatcher $events,
    ) {}

    public function all(): Collection
    {
        return $this->table()->orderBy('name')->get()->map(fn (object $row) => $this->hydrate($row));
    }

    public function find(string $id): ?User
    {
        $row = $this->table()->where('id', $id)->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->table()->where('email', strtolower(trim($email)))->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function count(): int
    {
        return $this->table()->count();
    }

    public function save(User $user): User
    {
        $existing = $this->findByEmail($user->email());

        if ($existing && $existing->id() !== $user->id()) {
            throw new InvalidArgumentException(__('A user with this email already exists.'));
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');
        $values = [
            'name' => $user->name(),
            'email' => $user->email(),
            'password' => (string) $user->passwordHash(),
            'super' => $user->isSuper(),
            'remember_token' => $user->getRememberToken(),
            'data' => json_encode(array_filter([
                'groups' => $user->groups() ?: null,
                'permissions' => $user->permissions() ?: null,
            ] + $user->data(), fn ($v) => $v !== null)),
            'updated_at' => $now,
        ];

        if ($user->id() && $this->table()->where('id', $user->id())->exists()) {
            $this->table()->where('id', $user->id())->update($values);
        } else {
            $user->setId($user->id() ?: (string) Str::ulid());
            $this->table()->insert(['id' => $user->id(), 'created_at' => $now] + $values);
        }

        $this->events->dispatch(new UserSaved($user));

        return $user;
    }

    public function delete(User $user): void
    {
        $this->table()->where('id', $user->id())->delete();
        $this->events->dispatch(new UserDeleted($user));
    }

    private function hydrate(object $row): User
    {
        $data = json_decode((string) $row->data, true) ?: [];
        $groups = array_values((array) ($data['groups'] ?? []));
        $permissions = array_values((array) ($data['permissions'] ?? []));
        unset($data['groups'], $data['permissions']);

        $user = User::make()
            ->setId($row->id)
            ->setName($row->name)
            ->setEmail($row->email)
            ->setPasswordHash($row->password)
            ->setSuper((bool) $row->super)
            ->setGroups($groups)
            ->setPermissions($permissions)
            ->setUpdatedAt($row->updated_at)
            ->setData($data);

        $user->setRememberToken($row->remember_token);

        return $user;
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_users');
    }
}
