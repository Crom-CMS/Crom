<?php

declare(strict_types=1);

namespace Crom\Routing;

use Crom\Content\Collection;
use Illuminate\Support\Carbon;

/**
 * Computes entry URIs from a collection route pattern such as "/blog/{slug}"
 * or "/{parent_uri}/{slug}". The homepage of a structured collection is "/":
 * the entry chosen as the root page, or otherwise the top-level slug "home".
 */
class UriBuilder
{
    /**
     * @param  array{slug?: ?string, date?: mixed, id?: ?string, parent?: ?string, site?: ?string, data?: array}  $attributes
     */
    public function build(Collection $collection, array $attributes, ?string $parentUri = null): ?string
    {
        $route = $collection->route($attributes['site'] ?? null);
        $slug = (string) ($attributes['slug'] ?? '');

        if ($route === null || $slug === '') {
            return null;
        }

        $id = isset($attributes['id']) && is_scalar($attributes['id']) ? (string) $attributes['id'] : null;
        $site = isset($attributes['site']) && is_scalar($attributes['site']) ? (string) $attributes['site'] : null;

        if ($collection->structured() && empty($attributes['parent']) && $collection->isHomepage($id, $slug, $site)) {
            return '/';
        }

        $date = isset($attributes['date']) && $attributes['date'] !== null ? Carbon::parse($attributes['date']) : null;
        $data = $attributes['data'] ?? [];

        $uri = preg_replace_callback('/\{\s*([a-z0-9_]+)\s*\}/i', function (array $match) use ($slug, $date, $parentUri, $attributes, $data, $collection) {
            return match ($match[1]) {
                'slug' => $slug,
                'parent_uri' => $parentUri === '/' ? '' : (string) $parentUri,
                'year' => $date?->format('Y') ?? '',
                'month' => $date?->format('m') ?? '',
                'day' => $date?->format('d') ?? '',
                'id' => (string) ($attributes['id'] ?? ''),
                'collection' => $collection->handle(),
                default => is_scalar($data[$match[1]] ?? null) ? (string) $data[$match[1]] : '',
            };
        }, $route) ?? $route;

        return self::normalize($uri);
    }

    public static function normalize(string $uri): string
    {
        $uri = '/'.trim((string) preg_replace('#/+#', '/', $uri), '/');

        return $uri;
    }
}
