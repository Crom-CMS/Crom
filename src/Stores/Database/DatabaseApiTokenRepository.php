<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Api\ApiToken;
use Crom\Contracts\ApiTokenRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * API tokens in the crom_api_tokens table.
 */
final class DatabaseApiTokenRepository implements ApiTokenRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function all(): Collection
    {
        return collect($this->db->table('crom_api_tokens')->orderBy('name')->get())
            ->map(fn ($row) => $this->hydrate((array) $row))
            ->values();
    }

    public function find(string $id): ?ApiToken
    {
        $row = $this->db->table('crom_api_tokens')->where('id', $id)->first();

        return $row ? $this->hydrate((array) $row) : null;
    }

    public function findByPlainText(string $plain): ?ApiToken
    {
        $hash = hash('sha256', $plain);
        $row = $this->db->table('crom_api_tokens')->where('token_hash', $hash)->first();

        return $row ? $this->hydrate((array) $row) : null;
    }

    public function save(ApiToken $token): ApiToken
    {
        $payload = [
            'name' => $token->name(),
            'token_hash' => $token->tokenHash(),
            'user_id' => $token->userId(),
            'abilities' => json_encode($token->abilities()),
            'expires_at' => $token->expiresAt(),
            'last_used_at' => $token->lastUsedAt(),
            'created_at' => $token->createdAt() ?? Carbon::now(),
            'updated_at' => Carbon::now(),
        ];

        if ($this->db->table('crom_api_tokens')->where('id', $token->id())->exists()) {
            $this->db->table('crom_api_tokens')->where('id', $token->id())->update($payload);
        } else {
            $this->db->table('crom_api_tokens')->insert(['id' => $token->id()] + $payload);
        }

        return $token;
    }

    public function delete(ApiToken $token): void
    {
        $this->db->table('crom_api_tokens')->where('id', $token->id())->delete();
    }

    public function create(string $name, ?string $userId, array $abilities = ['read'], ?\DateTimeInterface $expiresAt = null): array
    {
        $plain = 'crom_'.Str::random(40);
        $token = ApiToken::make(
            (string) Str::ulid(),
            $name,
            hash('sha256', $plain),
            $userId,
            $abilities === [] ? ['read'] : $abilities,
            $expiresAt ? Carbon::instance(\DateTimeImmutable::createFromInterface($expiresAt)) : null,
        );
        $this->save($token);

        return [$token, $plain];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hydrate(array $row): ApiToken
    {
        $abilities = $row['abilities'] ?? ['read'];
        if (is_string($abilities)) {
            $abilities = json_decode($abilities, true) ?: ['read'];
        }

        return ApiToken::make(
            (string) $row['id'],
            (string) ($row['name'] ?? 'Token'),
            (string) $row['token_hash'],
            isset($row['user_id']) && $row['user_id'] !== null ? (string) $row['user_id'] : null,
            array_values((array) $abilities),
            isset($row['expires_at']) && $row['expires_at'] ? Carbon::parse((string) $row['expires_at']) : null,
            isset($row['last_used_at']) && $row['last_used_at'] ? Carbon::parse((string) $row['last_used_at']) : null,
            isset($row['created_at']) && $row['created_at'] ? Carbon::parse((string) $row['created_at']) : null,
        );
    }
}
