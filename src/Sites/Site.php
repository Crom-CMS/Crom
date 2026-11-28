<?php

declare(strict_types=1);

namespace Crom\Sites;

use ArrayAccess;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Stringable;

/**
 * A configured site (language / domain / URL prefix).
 *
 * @implements ArrayAccess<string, mixed>
 */
final class Site implements Arrayable, ArrayAccess, JsonSerializable, Stringable
{
    /**
     * @param  array{name?: string, locale?: string, lang?: string, url?: string, direction?: string}  $attributes
     */
    public function __construct(
        private readonly string $handle,
        private readonly array $attributes = [],
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function name(): string
    {
        return (string) ($this->attributes['name'] ?? ucfirst($this->handle));
    }

    public function locale(): string
    {
        return (string) ($this->attributes['locale'] ?? $this->lang());
    }

    public function lang(): string
    {
        if (isset($this->attributes['lang']) && $this->attributes['lang'] !== '') {
            return (string) $this->attributes['lang'];
        }

        $locale = (string) ($this->attributes['locale'] ?? 'en');

        return str_contains($locale, '_') ? strstr($locale, '_', true) : $locale;
    }

    public function url(): string
    {
        $url = (string) ($this->attributes['url'] ?? '/');

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return rtrim($url, '/').'/';
        }

        $path = '/'.trim($url, '/');

        return $path === '/' ? '/' : rtrim($path, '/').'/';
    }

    /**
     * Path prefix for this site on the current host ("", "/fr", …). Empty for absolute URL sites.
     */
    public function pathPrefix(): string
    {
        $url = (string) ($this->attributes['url'] ?? '/');

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $path = '/'.trim((string) $path, '/');

            return $path === '/' ? '' : $path;
        }

        $path = '/'.trim($url, '/');

        return $path === '/' ? '' : rtrim($path, '/');
    }

    public function direction(): string
    {
        $dir = strtolower((string) ($this->attributes['direction'] ?? 'ltr'));

        return $dir === 'rtl' ? 'rtl' : 'ltr';
    }

    public function absoluteUrl(): string
    {
        $url = (string) ($this->attributes['url'] ?? '/');

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return rtrim($url, '/').'/';
        }

        $base = rtrim((string) (config('crom.site.url') ?: url('/')), '/');
        $prefix = $this->pathPrefix();

        return $prefix === '' ? $base.'/' : $base.$prefix.'/';
    }

    /**
     * Absolute URL for a site-relative URI ("/", "/about").
     */
    public function absoluteUri(string $uri): string
    {
        $uri = $uri === '' ? '/' : $uri;
        $prefix = $this->pathPrefix();
        $path = $uri === '/' ? ($prefix === '' ? '/' : $prefix.'/') : $prefix.$uri;

        $configUrl = (string) ($this->attributes['url'] ?? '/');

        if (str_starts_with($configUrl, 'http://') || str_starts_with($configUrl, 'https://')) {
            $parts = parse_url($configUrl);
            $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
            if (! empty($parts['port'])) {
                $origin .= ':'.$parts['port'];
            }
            $basePath = rtrim((string) ($parts['path'] ?? ''), '/');
            $full = $uri === '/' ? ($basePath === '' ? '/' : $basePath.'/') : $basePath.$uri;

            return $origin.$full;
        }

        $base = rtrim((string) (config('crom.site.url') ?: url('/')), '/');

        return $path === '/' ? $base.'/' : $base.$path;
    }

    public function toArray(): array
    {
        return [
            'handle' => $this->handle,
            'name' => $this->name(),
            'locale' => $this->locale(),
            'lang' => $this->lang(),
            'url' => $this->url(),
            'direction' => $this->direction(),
        ];
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists((string) $offset, $this->toArray());
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->toArray()[(string) $offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Site is immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Site is immutable.');
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->handle;
    }

    public function __get(string $key): mixed
    {
        return $this->offsetGet($key);
    }
}
