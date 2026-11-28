<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Full responses in Laravel's cache store.
 */
final class ApplicationCacher implements Cacher
{
    private const INDEX_KEY = 'crom.static.index';

    private const PAGE_PREFIX = 'crom.static.page.';

    public function __construct(private readonly UrlToolkit $urls) {}

    public function get(Request $request): ?CachedPage
    {
        $url = $this->urls->cacheUrl($request);
        if ($url === null) {
            return null;
        }

        $payload = $this->store()->get($this->pageKey($url));

        return $this->hydrate($payload);
    }

    public function put(Request $request, string $html, array $regionIds = []): void
    {
        $url = $this->urls->cacheUrl($request);
        if ($url === null) {
            return;
        }

        $this->store()->forever($this->pageKey($url), [
            'html' => $html,
            'regions' => array_values($regionIds),
        ]);
        $this->rememberUrl($url);
    }

    public function forget(string $url): void
    {
        $normalized = $this->normalizeForgetUrl($url);
        $this->store()->forget($this->pageKey($normalized));
        $this->forgetUrl($normalized);

        // Also try without host if a path was given.
        if (str_starts_with($url, '/')) {
            foreach ($this->index() as $cached) {
                if ($this->urls->pathFromUrl($cached) === $url || str_starts_with($this->urls->pathFromUrl($cached), $url.'?')) {
                    $this->store()->forget($this->pageKey($cached));
                    $this->forgetUrl($cached);
                }
            }
        }
    }

    public function forgetMatching(string $pattern): void
    {
        $patternPath = $this->urls->pathFromUrl($pattern);
        foreach ($this->index() as $cached) {
            $path = $this->urls->pathFromUrl($cached);
            // Strip query for pattern match.
            $pathOnly = explode('?', $path, 2)[0];
            if ($this->urls->matches($patternPath, $pathOnly)) {
                $this->store()->forget($this->pageKey($cached));
                $this->forgetUrl($cached);
            }
        }
    }

    public function flush(): void
    {
        foreach ($this->index() as $url) {
            $this->store()->forget($this->pageKey($url));
        }
        $this->store()->forever(self::INDEX_KEY, []);
    }

    public function count(): int
    {
        return count($this->index());
    }

    public function pathForUrl(string $url): ?string
    {
        return null;
    }

    private function store(): CacheRepository
    {
        return Cache::store();
    }

    private function pageKey(string $cacheUrl): string
    {
        return self::PAGE_PREFIX.sha1($cacheUrl);
    }

    /**
     * @return list<string>
     */
    private function index(): array
    {
        $index = $this->store()->get(self::INDEX_KEY, []);

        return is_array($index) ? array_values(array_map('strval', $index)) : [];
    }

    private function rememberUrl(string $url): void
    {
        $index = $this->index();
        if (! in_array($url, $index, true)) {
            $index[] = $url;
            $this->store()->forever(self::INDEX_KEY, $index);
        }
    }

    private function forgetUrl(string $url): void
    {
        $this->store()->forever(self::INDEX_KEY, array_values(array_filter(
            $this->index(),
            fn (string $item) => $item !== $url,
        )));
    }

    private function normalizeForgetUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            $parts = parse_url($url);
            $host = strtolower((string) ($parts['host'] ?? 'localhost'));
            if (! empty($parts['port'])) {
                $host .= ':'.$parts['port'];
            }
            $path = (string) ($parts['path'] ?? '/');
            $path = $path === '' ? '/' : $path;
            $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

            return $host.$path.$query;
        }

        if (preg_match('#^[^/]+/#', $url)) {
            return $url;
        }

        $host = strtolower((string) (parse_url((string) (config('crom.site.url') ?: config('app.url') ?: 'http://localhost'), PHP_URL_HOST) ?: 'localhost'));

        return $host.($url === '' ? '/' : $url);
    }

    private function hydrate(mixed $payload): ?CachedPage
    {
        if (! is_array($payload) || ! isset($payload['html']) || ! is_string($payload['html'])) {
            return null;
        }

        $regions = array_values(array_map('strval', (array) ($payload['regions'] ?? [])));

        return new CachedPage($payload['html'], $regions);
    }
}
