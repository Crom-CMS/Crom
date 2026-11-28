<?php

declare(strict_types=1);

namespace Crom\Content;

use Crom\Auth\Permissions;
use Crom\Content\Concerns\HasData;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\UserRepository;
use Crom\Cp\Auth\ResetPasswordNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * A control panel user. Super admins bypass permission checks; everyone else
 * needs the `cp` ability (via groups or direct permissions) to enter the CP.
 */
class User implements Authenticatable, CanResetPassword
{
    use HasData;
    use Notifiable;

    public ?string $id = null;

    public string $name = '';

    public string $email = '';

    private ?string $password = null;

    private bool $super = true;

    /** @var array<int, string> */
    private array $groups = [];

    /** @var array<int, string> direct permissions in addition to groups */
    private array $permissions = [];

    private ?string $rememberToken = null;

    private ?Carbon $updatedAt = null;

    public static function make(): self
    {
        return new self;
    }

    public function id(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = strtolower(trim($email));

        return $this;
    }

    public function passwordHash(): ?string
    {
        return $this->password;
    }

    public function setPasswordHash(?string $hash): static
    {
        $this->password = $hash;

        return $this;
    }

    public function setPassword(string $plain): static
    {
        $this->password = Hash::make($plain);

        return $this;
    }

    public function isSuper(): bool
    {
        return $this->super;
    }

    public function setSuper(bool $super): static
    {
        $this->super = $super;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @param  array<int, string>  $groups
     */
    public function setGroups(array $groups): static
    {
        $this->groups = array_values(array_unique(array_filter(array_map(
            fn ($g) => is_string($g) ? trim($g) : '',
            $groups,
        ))));

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function permissions(): array
    {
        return $this->permissions;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function setPermissions(array $permissions): static
    {
        $this->permissions = array_values(array_unique(array_filter(array_map(
            fn ($p) => is_string($p) ? trim($p) : '',
            $permissions,
        ))));

        return $this;
    }

    /**
     * Every permission from this user and their groups.
     *
     * @return array<int, string>
     */
    public function allPermissions(): array
    {
        $permissions = $this->permissions;

        foreach ($this->groups as $handle) {
            $group = app(GroupRepository::class)->find($handle);

            if ($group) {
                array_push($permissions, ...$group->permissions());
            }
        }

        return array_values(array_unique($permissions));
    }

    public function can(string $ability): bool
    {
        if ($this->super) {
            return true;
        }

        return Permissions::allows($this->allPermissions(), $ability);
    }

    public function cannot(string $ability): bool
    {
        return ! $this->can($ability);
    }

    public function updatedAt(): ?Carbon
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(mixed $date): static
    {
        $this->updatedAt = $date === null ? null : Carbon::parse($date);

        return $this;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name ?: $this->email)) ?: [];

        return strtoupper(implode('', array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2))));
    }

    public function save(): static
    {
        app(UserRepository::class)->save($this);

        return $this;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->id;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    public function getRememberToken(): ?string
    {
        return $this->rememberToken;
    }

    public function setRememberToken($value): void
    {
        $this->rememberToken = $value;
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->email;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function getKey(): ?string
    {
        return $this->id;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'super' => $this->super,
            'groups' => $this->groups,
            'permissions' => $this->permissions,
        ] + $this->data;
    }
}
