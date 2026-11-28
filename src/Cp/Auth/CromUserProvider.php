<?php

declare(strict_types=1);

namespace Crom\Cp\Auth;

use Crom\Content\User;
use Crom\Contracts\UserRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Laravel user provider backed by Crom's UserRepository (file or database).
 */
class CromUserProvider implements UserProvider
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Hasher $hasher,
    ) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        return is_string($identifier) ? $this->users->find($identifier) : null;
    }

    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        $user = $this->retrieveById($identifier);

        return $user && $user->getRememberToken() && hash_equals($user->getRememberToken(), (string) $token) ? $user : null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void
    {
        if ($user instanceof User) {
            $user->setRememberToken($token);
            $this->users->save($user);
        }
    }

    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        $email = $credentials['email'] ?? null;

        return is_string($email) && $email !== '' ? $this->users->findByEmail($email) : null;
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $password = $credentials['password'] ?? null;

        return is_string($password) && $user->getAuthPassword() !== '' && $this->hasher->check($password, $user->getAuthPassword());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        if ($user instanceof User && ($force || $this->hasher->needsRehash($user->getAuthPassword()))) {
            $user->setPasswordHash($this->hasher->make($credentials['password']));
            $this->users->save($user);
        }
    }
}
