<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Api\ApiToken;
use Illuminate\Support\Collection;

/**
 * Persist hashed API tokens (file or database).
 */
interface ApiTokenRepository
{
    /**
     * @return Collection<int, ApiToken>
     */
    public function all(): Collection;

    public function find(string $id): ?ApiToken;

    public function findByPlainText(string $plain): ?ApiToken;

    public function save(ApiToken $token): ApiToken;

    public function delete(ApiToken $token): void;

    /**
     * Create a token; returns [ApiToken $model, string $plainText].
     *
     * @param  array<int, string>  $abilities
     * @return array{0: ApiToken, 1: string}
     */
    public function create(string $name, ?string $userId, array $abilities = ['read'], ?\DateTimeInterface $expiresAt = null): array;
}
