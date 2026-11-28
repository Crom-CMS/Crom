<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\User;
use Crom\Contracts\UserRepository;
use Crom\Events\UserDeleted;
use Crom\Events\UserSaved;
use Crom\Support\Files;
use Crom\Support\InvalidPathException;
use Crom\Support\Yaml;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Users stored as content/users/{email}.yaml.
 */
class FileUserRepository implements UserRepository
{
    /** @var array<string, array>|null raw data keyed by file path */
    private ?array $cache = null;

    public function __construct(
        private readonly string $contentPath,
        private readonly Dispatcher $events,
    ) {}

    public function all(): Collection
    {
        return (new Collection($this->raw()))
            ->map(fn (array $raw, string $path) => $this->hydrate($raw, $path))
            ->sortBy(fn (User $user) => strtolower($user->name()))
            ->values();
    }

    public function find(string $id): ?User
    {
        foreach ($this->raw() as $path => $raw) {
            if (($raw['id'] ?? null) === $id) {
                return $this->hydrate($raw, $path);
            }
        }

        return null;
    }

    public function findByEmail(string $email): ?User
    {
        $email = strtolower(trim($email));

        foreach ($this->raw() as $path => $raw) {
            if (strtolower((string) ($raw['email'] ?? basename($path, '.yaml'))) === $email) {
                return $this->hydrate($raw, $path);
            }
        }

        return null;
    }

    public function count(): int
    {
        return count($this->raw());
    }

    public function save(User $user): User
    {
        $existing = $this->findByEmail($user->email());

        if ($existing && $existing->id() !== $user->id()) {
            throw new InvalidArgumentException(__('A user with this email already exists.'));
        }

        $user->setId($user->id() ?: (string) Str::ulid());
        $previous = $this->find($user->id());

        $contents = [
            'id' => $user->id(),
            'name' => $user->name(),
            'email' => $user->email(),
            'password' => $user->passwordHash(),
            'super' => $user->isSuper(),
            'groups' => $user->groups() ?: null,
            'permissions' => $user->permissions() ?: null,
            'remember_token' => $user->getRememberToken(),
        ] + $user->data();

        $path = $this->path($user->email());
        Files::atomicWrite($path, Yaml::dump(array_filter($contents, fn ($v) => $v !== null)));

        if ($previous && $this->path($previous->email()) !== $path) {
            Files::delete($this->path($previous->email()));
        }

        $this->cache = null;
        $this->events->dispatch(new UserSaved($user));

        return $user;
    }

    public function delete(User $user): void
    {
        Files::delete($this->path($user->email()));
        $this->cache = null;
        $this->events->dispatch(new UserDeleted($user));
    }

    private function hydrate(array $raw, string $path): User
    {
        $user = User::make()
            ->setId($raw['id'] ?? null)
            ->setName((string) ($raw['name'] ?? ''))
            ->setEmail((string) ($raw['email'] ?? basename($path, '.yaml')))
            ->setPasswordHash($raw['password'] ?? null)
            ->setSuper((bool) ($raw['super'] ?? false))
            ->setGroups(array_values((array) ($raw['groups'] ?? [])))
            ->setPermissions(array_values((array) ($raw['permissions'] ?? [])))
            ->setUpdatedAt(date('Y-m-d H:i:s', (int) @filemtime($path)))
            ->setData(array_diff_key($raw, array_flip(['id', 'name', 'email', 'password', 'super', 'groups', 'permissions', 'remember_token'])));

        $user->setRememberToken($raw['remember_token'] ?? null);

        return $user;
    }

    private function raw(): array
    {
        if ($this->cache === null) {
            $this->cache = [];

            foreach (glob($this->contentPath.'/users/*.yaml') ?: [] as $file) {
                $raw = Yaml::parseFile($file);

                if (empty($raw['id'])) {
                    $raw = ['id' => (string) Str::ulid()] + $raw;
                    Files::atomicWrite($file, Yaml::dump($raw));
                }

                $this->cache[$file] = $raw;
            }
        }

        return $this->cache;
    }

    private function path(string $email): string
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || str_contains($email, '/')) {
            throw new InvalidPathException('Invalid email address.');
        }

        return $this->contentPath.'/users/'.$email.'.yaml';
    }
}
