<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Illuminate\Http\Request;

/**
 * Stores and retrieves full-page HTML for static caching.
 */
interface Cacher
{
    public function get(Request $request): ?CachedPage;

    public function put(Request $request, string $html, array $regionIds = []): void;

    public function forget(string $url): void;

    /**
     * Forget every URL matching a pattern (`*` = any segment remainder).
     */
    public function forgetMatching(string $pattern): void;

    public function flush(): void;

    public function count(): int;

    /**
     * Absolute filesystem path for a URL (file strategy), or null.
     */
    public function pathForUrl(string $url): ?string;
}
