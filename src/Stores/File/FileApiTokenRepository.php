<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Api\ApiToken;
use Crom\Contracts\ApiTokenRepository;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * API tokens as YAML files under storage/crom/api-tokens/{id}.yaml.
 */
final class FileApiTokenRepository implements ApiTokenRepository
{
    public function __construct(private readonly string $path) {}

    public function all(): Collection
    {
        if (! is_dir($this->path)) {
            return collect();
        }

        $tokens = [];

        foreach (glob($this->path.'/*.yaml') ?: [] as $file) {
            $raw = Yaml::parseFile($file);
            if (is_array($raw) && isset($raw['id'], $raw['token_hash'])) {
                $tokens[] = $this->hydrate($raw);
            }
        }

        return collect($tokens)->sortBy(fn (ApiToken $t) => $t->name())->values();
    }

    public function find(string $id): ?ApiToken
    {
        $file = $this->file($id);

        if (! is_file($file)) {
            return null;
        }

        $raw = Yaml::parseFile($file);

        return is_array($raw) && isset($raw['token_hash']) ? $this->hydrate($raw) : null;
    }

    public function findByPlainText(string $plain): ?ApiToken
    {
        $hash = hash('sha256', $plain);

        foreach ($this->all() as $token) {
            if (hash_equals($token->tokenHash(), $hash)) {
                return $token;
            }
        }

        return null;
    }

    public function save(ApiToken $token): ApiToken
    {
        Files::atomicWrite($this->file($token->id()), Yaml::dump([
            'id' => $token->id(),
            'name' => $token->name(),
            'token_hash' => $token->tokenHash(),
            'user_id' => $token->userId(),
            'abilities' => $token->abilities(),
            'expires_at' => $token->expiresAt()?->toIso8601String(),
            'last_used_at' => $token->lastUsedAt()?->toIso8601String(),
            'created_at' => $token->createdAt()?->toIso8601String(),
        ]));

        return $token;
    }

    public function delete(ApiToken $token): void
    {
        $file = $this->file($token->id());

        if (is_file($file)) {
            unlink($file);
        }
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

    private function file(string $id): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $id) ?: 'invalid';

        return $this->path.'/'.$safe.'.yaml';
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function hydrate(array $raw): ApiToken
    {
        return ApiToken::make(
            (string) $raw['id'],
            (string) ($raw['name'] ?? 'Token'),
            (string) $raw['token_hash'],
            isset($raw['user_id']) ? (string) $raw['user_id'] : null,
            array_values((array) ($raw['abilities'] ?? ['read'])),
            isset($raw['expires_at']) ? Carbon::parse((string) $raw['expires_at']) : null,
            isset($raw['last_used_at']) ? Carbon::parse((string) $raw['last_used_at']) : null,
            isset($raw['created_at']) ? Carbon::parse((string) $raw['created_at']) : null,
        );
    }
}
