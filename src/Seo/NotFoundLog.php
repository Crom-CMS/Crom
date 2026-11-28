<?php

declare(strict_types=1);

namespace Crom\Seo;

use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Rolling log of 404 hits (URI → count, last seen). Stored as YAML under storage.
 */
class NotFoundLog
{
    public function __construct(
        private readonly string $path,
        private readonly int $limit = 200,
    ) {}

    /**
     * @return Collection<int, array{uri: string, hits: int, last_seen: string, referer: ?string}>
     */
    public function all(): Collection
    {
        if (! is_file($this->path)) {
            return collect();
        }

        $data = Yaml::parseFile($this->path);

        return collect($data['entries'] ?? [])
            ->filter(fn ($row) => is_array($row) && isset($row['uri']))
            ->values();
    }

    public function record(string $uri, ?string $referer = null): void
    {
        $uri = Redirect::normalizeUri($uri) ?? '/'.trim($uri, '/');
        $entries = $this->all()->keyBy('uri');
        $existing = $entries->get($uri, ['uri' => $uri, 'hits' => 0, 'last_seen' => null, 'referer' => null]);
        $existing['hits'] = (int) ($existing['hits'] ?? 0) + 1;
        $existing['last_seen'] = now()->toDateTimeString();
        if ($referer) {
            $existing['referer'] = mb_substr($referer, 0, 500);
        }
        $entries[$uri] = $existing;

        $sorted = $entries->sortByDesc(fn ($row) => [$row['hits'], $row['last_seen'] ?? ''])->take($this->limit)->values()->all();

        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($this->path, Yaml::dump(['entries' => $sorted]));
    }

    public function clear(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function forget(string $uri): void
    {
        $uri = Redirect::normalizeUri($uri) ?? $uri;
        $this->write($this->all()->reject(fn ($row) => ($row['uri'] ?? '') === $uri)->values()->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function write(array $entries): void
    {
        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->path, Yaml::dump(['entries' => array_values($entries)]));
    }
}
