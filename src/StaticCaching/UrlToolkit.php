<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Illuminate\Http\Request;

/**
 * Normalizes URLs, builds cache keys, and applies query-string modes / exclusions.
 */
final class UrlToolkit
{
    public function strategy(): ?string
    {
        $strategy = config('crom.static_caching.strategy');

        if ($strategy === null || $strategy === '' || $strategy === false) {
            return null;
        }

        $strategy = strtolower((string) $strategy);

        return in_array($strategy, ['app', 'file'], true) ? $strategy : null;
    }

    public function enabled(): bool
    {
        return $this->strategy() !== null;
    }

    /**
     * Request URL path suitable for caching ("/", "/about", "/fr/about").
     */
    public function requestPath(Request $request): string
    {
        $path = '/'.trim($request->getPathInfo(), '/');

        return $path === '/' ? '/' : (rtrim($path, '/') ?: '/');
    }

    /**
     * Cache key URL including host and the query string contribution.
     * Returns null when the request must bypass the cache (query mode).
     */
    public function cacheUrl(Request $request): ?string
    {
        $path = $this->requestPath($request);
        $query = $this->querySuffix($request);

        if ($query === false) {
            return null;
        }

        $host = strtolower($request->getHost());
        if ($port = $request->getPort()) {
            $default = $request->isSecure() ? 443 : 80;
            if ((int) $port !== $default) {
                $host .= ':'.$port;
            }
        }

        return $host.$path.($query !== '' ? '?'.$query : '');
    }

    /**
     * @return string|false  false = bypass cache
     */
    public function querySuffix(Request $request): string|false
    {
        $mode = strtolower((string) config('crom.static_caching.query.mode', 'ignore'));
        $params = $request->query();

        // Preview is never cached (also checked by the middleware).
        unset($params['preview']);

        if ($params === []) {
            return '';
        }

        if ($mode === 'bypass') {
            return false;
        }

        if ($mode === 'ignore') {
            return '';
        }

        // include
        $allowed = array_map('strval', (array) config('crom.static_caching.query.params', []));
        $filtered = [];
        foreach ($params as $key => $value) {
            if (in_array((string) $key, $allowed, true)) {
                $filtered[(string) $key] = $value;
            }
        }

        if ($filtered === []) {
            return '';
        }

        ksort($filtered);

        return http_build_query($filtered);
    }

    public function isExcludedUrl(string $path): bool
    {
        foreach ((array) config('crom.static_caching.exclude.urls', []) as $pattern) {
            if ($this->matches((string) $pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    public function isExcludedCollection(?string $collection): bool
    {
        if ($collection === null || $collection === '') {
            return false;
        }

        return in_array($collection, array_map('strval', (array) config('crom.static_caching.exclude.collections', [])), true);
    }

    /**
     * Glob-style match: `*` matches any remainder (including `/`).
     */
    public function matches(string $pattern, string $path): bool
    {
        $pattern = $pattern === '' ? '/' : $pattern;
        $path = $path === '' ? '/' : $path;

        if (! str_contains($pattern, '*')) {
            return $pattern === $path;
        }

        $regex = '/^'.str_replace('\\*', '.*', preg_quote($pattern, '/')).'$/';

        return (bool) preg_match($regex, $path);
    }

    /**
     * Relative URL path from a cache URL or site path ("/about", "/fr/blog?x=1").
     */
    public function pathFromUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            $parts = parse_url($url);
            $path = (string) ($parts['path'] ?? '/');
            $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

            return ($path === '' ? '/' : $path).$query;
        }

        // host/path or /path
        if (preg_match('#^[^/]+(/.*)$#', $url, $m)) {
            return $m[1];
        }

        return str_starts_with($url, '/') ? $url : '/'.$url;
    }

    /**
     * Filesystem-relative path under the static root for a cache URL.
     * `{host}/{path}_{query-hash}.html` — home is `{host}/_.html`.
     */
    public function fileRelativePath(string $cacheUrl): string
    {
        $host = 'localhost';
        $path = '/';
        $query = '';

        if (preg_match('#^([^/]+)(/[^?]*)?(?:\?(.*))?$#', $cacheUrl, $m)) {
            $host = $m[1];
            $path = isset($m[2]) && $m[2] !== '' ? $m[2] : '/';
            $query = $m[3] ?? '';
        }

        $host = preg_replace('/[^A-Za-z0-9._:-]/', '_', $host) ?: 'localhost';
        $trimmed = trim($path, '/');
        $hash = $query === '' ? '' : substr(sha1($query), 0, 12);

        if ($trimmed === '') {
            return $host.'/_'.$hash.'.html';
        }

        $segments = explode('/', $trimmed);
        $safe = array_map(fn (string $s) => preg_replace('/[^A-Za-z0-9._-]/', '_', $s) ?: '_', $segments);
        $last = array_pop($safe);
        $dir = $safe === [] ? '' : implode('/', $safe).'/';

        return $host.'/'.$dir.$last.'_'.$hash.'.html';
    }
}
