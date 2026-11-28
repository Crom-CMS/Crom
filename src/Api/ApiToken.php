<?php

declare(strict_types=1);

namespace Crom\Api;

use Illuminate\Support\Carbon;

/**
 * A hashed API token. The plain text is shown once at creation.
 */
final class ApiToken
{
    public function __construct(
        private string $id,
        private string $name,
        private string $tokenHash,
        private ?string $userId = null,
        /** @var array<int, string> */
        private array $abilities = ['read'],
        private ?Carbon $expiresAt = null,
        private ?Carbon $lastUsedAt = null,
        private ?Carbon $createdAt = null,
    ) {
        $this->createdAt ??= Carbon::now();
    }

    public static function make(
        string $id,
        string $name,
        string $tokenHash,
        ?string $userId = null,
        array $abilities = ['read'],
        ?Carbon $expiresAt = null,
        ?Carbon $lastUsedAt = null,
        ?Carbon $createdAt = null,
    ): self {
        return new self($id, $name, $tokenHash, $userId, $abilities, $expiresAt, $lastUsedAt, $createdAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    /**
     * @return array<int, string>
     */
    public function abilities(): array
    {
        return $this->abilities;
    }

    /**
     * @param  array<int, string>  $abilities
     */
    public function setAbilities(array $abilities): self
    {
        $this->abilities = array_values(array_unique(array_filter($abilities, fn ($a) => is_string($a) && $a !== '')));

        return $this;
    }

    public function expiresAt(): ?Carbon
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?Carbon $expiresAt): self
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function lastUsedAt(): ?Carbon
    {
        return $this->lastUsedAt;
    }

    public function touchLastUsed(): self
    {
        $this->lastUsedAt = Carbon::now();

        return $this;
    }

    public function createdAt(): ?Carbon
    {
        return $this->createdAt;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }

    /**
     * Check ability for a resource action.
     *
     * Broad: "read" / "write". Per resource: "entries", "globals", …
     * Write-specific: "entries:write", "terms:write", "forms:write".
     */
    public function can(string $action, string $resource): bool
    {
        $abilities = $this->abilities;

        if (in_array('*', $abilities, true)) {
            return true;
        }

        if ($action === 'read') {
            return in_array('read', $abilities, true)
                || in_array($resource, $abilities, true)
                || in_array($resource.':read', $abilities, true);
        }

        if ($action === 'write') {
            // Taxonomies write endpoints also accept terms:write (spec wording).
            $aliases = $resource === 'taxonomies'
                ? ['taxonomies:write', 'terms:write']
                : [$resource.':write'];

            return in_array('write', $abilities, true)
                || count(array_intersect($aliases, $abilities)) > 0;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'user_id' => $this->userId,
            'abilities' => $this->abilities,
            'expires_at' => $this->expiresAt?->toIso8601String(),
            'last_used_at' => $this->lastUsedAt?->toIso8601String(),
            'created_at' => $this->createdAt?->toIso8601String(),
        ];
    }
}
