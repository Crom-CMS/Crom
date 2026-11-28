<?php

declare(strict_types=1);

namespace Crom\Sites;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Configured sites and the current site for this request.
 *
 * When config('crom.sites') is null, sites are loaded from content/sites.yaml
 * (or the settings DB bag). A non-null array (including []) is config-locked.
 */
class Sites
{
    private ?Site $current = null;

    /** @var Collection<string, Site>|null */
    private ?Collection $all = null;

    /**
     * True when crom.sites is set explicitly in config (not CP-managed).
     */
    public function configLocked(): bool
    {
        return config('crom.sites') !== null;
    }

    /**
     * @return Collection<string, Site>
     */
    public function all(): Collection
    {
        return $this->all ??= $this->load();
    }

    public function find(string $handle): ?Site
    {
        return $this->all()->get($handle);
    }

    public function default(): Site
    {
        return $this->all()->first() ?? $this->implicitDefault();
    }

    public function current(): Site
    {
        return $this->current ??= $this->default();
    }

    public function setCurrent(?Site $site): void
    {
        $this->current = $site;
    }

    public function setCurrentHandle(string $handle): Site
    {
        $site = $this->find($handle) ?? throw new \InvalidArgumentException("Unknown site [{$handle}].");
        $this->current = $site;

        return $site;
    }

    /**
     * True when multi-site content folders / site-aware routing apply.
     */
    public function enabled(): bool
    {
        $configured = config('crom.sites');

        if (is_array($configured)) {
            return $configured !== [];
        }

        // CP-managed (null): enabled when the stored list has a non-default site or 2+.
        try {
            $stored = app(\Crom\Contracts\SettingsRepository::class)->get('sites');
        } catch (\Throwable) {
            return false;
        }

        if ($stored === []) {
            return false;
        }

        if (array_is_list($stored)) {
            $handles = array_values(array_filter(array_map(
                fn ($row) => is_array($row) ? (string) ($row['handle'] ?? '') : '',
                $stored
            )));
        } else {
            $handles = array_map('strval', array_keys($stored));
        }

        if (count($handles) > 1) {
            return true;
        }

        return ($handles[0] ?? 'default') !== 'default';
    }

    /**
     * Content uses per-site folders when multi-site is configured.
     */
    public function usesSiteFolders(): bool
    {
        return $this->enabled();
    }

    /**
     * Resolve the current site from the request (host, then longest path prefix).
     */
    public function resolveFromRequest(Request $request): Site
    {
        if (! $this->enabled()) {
            return $this->current = $this->default();
        }

        $host = strtolower($request->getHost());
        $path = '/'.trim($request->path(), '/');
        $path = $path === '/' ? '/' : $path;

        $byHost = null;

        foreach ($this->all() as $site) {
            $url = (string) ($site->toArray()['url'] ?? '');
            $raw = (string) (config('crom.sites.'.$site->handle().'.url') ?? $url);

            if (! str_starts_with($raw, 'http://') && ! str_starts_with($raw, 'https://')) {
                continue;
            }

            $siteHost = strtolower((string) parse_url($raw, PHP_URL_HOST));

            if ($siteHost !== '' && $siteHost === $host) {
                $byHost = $site;
                break;
            }
        }

        if ($byHost) {
            return $this->current = $byHost;
        }

        $best = null;
        $bestLen = -1;

        foreach ($this->all() as $site) {
            $prefix = $site->pathPrefix();

            if ($prefix === '') {
                if ($best === null) {
                    $best = $site;
                    $bestLen = 0;
                }

                continue;
            }

            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                $len = strlen($prefix);

                if ($len > $bestLen) {
                    $best = $site;
                    $bestLen = $len;
                }
            }
        }

        return $this->current = $best ?? $this->default();
    }

    /**
     * Strip the current site's path prefix from a request path → site-relative URI.
     */
    public function stripPrefix(string $path, ?Site $site = null): string
    {
        $site ??= $this->current();
        $path = '/'.trim($path, '/');
        $path = $path === '' ? '/' : $path;
        $prefix = $site->pathPrefix();

        if ($prefix === '') {
            return $path;
        }

        if ($path === $prefix) {
            return '/';
        }

        if (str_starts_with($path, $prefix.'/')) {
            $rest = substr($path, strlen($prefix));

            return $rest === '' ? '/' : $rest;
        }

        return $path;
    }

    public function flush(): void
    {
        $this->all = null;
        $this->current = null;
    }

    /**
     * @return Collection<string, Site>
     */
    private function load(): Collection
    {
        $configured = config('crom.sites');

        if (is_array($configured)) {
            if ($configured === []) {
                $site = $this->implicitDefault();

                return collect([$site->handle() => $site]);
            }

            $sites = collect();
            foreach ($configured as $handle => $attributes) {
                $sites->put((string) $handle, new Site((string) $handle, is_array($attributes) ? $attributes : []));
            }

            return $sites;
        }

        // CP-managed (config null): load from settings repository.
        $fromFile = $this->loadFromRepository();
        if ($fromFile->isNotEmpty()) {
            return $fromFile;
        }

        $site = $this->implicitDefault();

        return collect([$site->handle() => $site]);
    }

    /**
     * @return Collection<string, Site>
     */
    private function loadFromRepository(): Collection
    {
        try {
            $raw = app(\Crom\Contracts\SettingsRepository::class)->get('sites');
        } catch (\Throwable) {
            return collect();
        }

        if ($raw === []) {
            return collect();
        }

        $sites = collect();

        if (array_is_list($raw)) {
            foreach ($raw as $row) {
                if (! is_array($row) || empty($row['handle'])) {
                    continue;
                }
                $handle = (string) $row['handle'];
                unset($row['handle']);
                $sites->put($handle, new Site($handle, $row));
            }
        } else {
            foreach ($raw as $handle => $attributes) {
                $sites->put((string) $handle, new Site((string) $handle, is_array($attributes) ? $attributes : []));
            }
        }

        return $sites;
    }

    private function implicitDefault(): Site
    {
        return new Site('default', [
            'name' => (string) config('crom.site.name', 'Crom Site'),
            'locale' => (string) config('crom.site.locale', 'en'),
            'lang' => (string) config('crom.site.locale', 'en'),
            'url' => '/',
            'direction' => 'ltr',
        ]);
    }
}
