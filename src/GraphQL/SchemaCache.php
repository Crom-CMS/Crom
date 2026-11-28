<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use GraphQL\Type\Schema;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Memoize the GraphQL schema for the request and across requests in the same
 * PHP worker (process-level static). Schema instances hold closures and are not
 * written to the cache store — only the fingerprint is persisted there.
 *
 * Cold builds with the starter kit + 20 nested-replicator blueprints measured
 * well under 20 ms on typical hardware, so we keep constructing types in PHP
 * (with typeLoader) rather than SDL/AST round-trips. See docs/DECISIONS.md.
 */
final class SchemaCache
{
    private const FINGERPRINT_KEY = 'crom.graphql.schema.fingerprint';

    /** @var array{fingerprint: string, schema: Schema}|null */
    private static ?array $process = null;

    private ?Schema $memory = null;

    private ?string $memoryFingerprint = null;

    public function __construct(private readonly SchemaBuilder $builder) {}

    public function get(): Schema
    {
        $fingerprint = $this->fingerprint();

        if ($this->memory !== null && $this->memoryFingerprint === $fingerprint) {
            return $this->memory;
        }

        if (self::$process !== null && self::$process['fingerprint'] === $fingerprint) {
            $this->memory = self::$process['schema'];
            $this->memoryFingerprint = $fingerprint;

            return $this->memory;
        }

        $schema = $this->builder->build();
        $this->memory = $schema;
        $this->memoryFingerprint = $fingerprint;
        self::$process = ['fingerprint' => $fingerprint, 'schema' => $schema];

        $ttl = max(0, (int) config('crom.graphql.schema_cache', 3600));
        if ($ttl > 0) {
            $this->store()->put(self::FINGERPRINT_KEY, $fingerprint, $ttl);
        }

        return $schema;
    }

    /**
     * Expose the in-memory schema to the process cache (used by the performance test).
     */
    public function rememberProcess(): void
    {
        if ($this->memory !== null && $this->memoryFingerprint !== null) {
            self::$process = [
                'fingerprint' => $this->memoryFingerprint,
                'schema' => $this->memory,
            ];
        }
    }

    public function forget(): void
    {
        $this->memory = null;
        $this->memoryFingerprint = null;
        self::$process = null;
        $this->store()->forget(self::FINGERPRINT_KEY);
    }

    public function handleBlueprintChanged(): void
    {
        $this->forget();
    }

    /**
     * Whether the cached fingerprint (if any) still matches the live one.
     */
    public function isFresh(): bool
    {
        $cached = $this->store()->get(self::FINGERPRINT_KEY);

        return is_string($cached) && $cached === $this->fingerprint();
    }

    public function fingerprint(): string
    {
        $paths = [
            (string) config('crom.paths.blueprints'),
            (string) config('crom.paths.fieldsets'),
        ];
        $parts = array_map(fn (string $path) => $this->dirStamp($path), $paths);

        try {
            $collections = app(\Crom\Contracts\CollectionRepository::class)->all()
                ->map(fn ($c) => $c->handle().':'.implode(',', $c->blueprintHandles()))
                ->sort()
                ->implode(';');
            $taxonomies = app(\Crom\Contracts\TaxonomyRepository::class)->all()
                ->map(fn ($t) => $t->handle())
                ->sort()
                ->implode(',');
            $globals = app(\Crom\Contracts\GlobalRepository::class)->all()
                ->map(fn ($g) => $g->handle())
                ->sort()
                ->implode(',');
        } catch (\Throwable) {
            $collections = $taxonomies = $globals = '';
        }

        $parts[] = $collections;
        $parts[] = $taxonomies;
        $parts[] = $globals;
        $parts[] = config('crom.graphql.write') ? '1' : '0';
        $parts[] = $this->introspectionEnabled() ? '1' : '0';

        return sha1(implode('|', $parts));
    }

    public function introspectionEnabled(): bool
    {
        $configured = config('crom.graphql.introspection');

        if ($configured === null || $configured === '') {
            return ! app()->environment('production');
        }

        return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
    }

    private function dirStamp(string $path): string
    {
        if ($path === '' || ! is_dir($path)) {
            return 'missing';
        }

        $max = filemtime($path) ?: 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $max = max($max, (int) $file->getMTime());
            }
        }

        return (string) $max;
    }

    private function store(): CacheRepository
    {
        $name = config('crom.index.cache_store');

        return $name ? Cache::store($name) : Cache::store();
    }
}
