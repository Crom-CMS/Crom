<?php

declare(strict_types=1);

namespace Crom\Api;

use ArrayAccess;
use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Content\User;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use JsonSerializable;
use Stringable;

/**
 * Convert augmented values into JSON-safe structures (default toApi path).
 */
final class JsonSafe
{
    public static function make(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 8) {
            return null;
        }

        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value instanceof Htmlable) {
            return (string) $value->toHtml();
        }

        if ($value instanceof Asset) {
            return self::asset($value);
        }

        if ($value instanceof Entry) {
            return [
                'id' => $value->id(),
                'title' => $value->title(),
                'url' => $value->url(),
                'api_url' => self::entryApiUrl($value),
            ];
        }

        if ($value instanceof Term) {
            return [
                'slug' => $value->slug(),
                'title' => $value->title(),
                'taxonomy' => $value->taxonomyHandle(),
                'url' => $value->url(),
                'api_url' => self::termApiUrl($value),
            ];
        }

        if ($value instanceof User) {
            return [
                'id' => $value->id(),
                'name' => $value->name(),
                'email' => $value->email(),
            ];
        }

        if ($value instanceof Collection) {
            return $value->map(fn ($item) => self::make($item, $depth + 1))->values()->all();
        }

        if ($value instanceof Arrayable) {
            return self::make($value->toArray(), $depth + 1);
        }

        if ($value instanceof JsonSerializable) {
            return self::make($value->jsonSerialize(), $depth + 1);
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        if (is_array($value) || $value instanceof ArrayAccess) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[is_string($key) || is_int($key) ? $key : (string) $key] = self::make($item, $depth + 1);
            }

            return $out;
        }

        if (is_object($value) && isset($value->value, $value->label)) {
            return ['value' => $value->value, 'label' => $value->label];
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function asset(Asset $asset): array
    {
        $data = [
            'id' => $asset->path(),
            'path' => $asset->path(),
            'url' => $asset->url(),
            'alt' => $asset->alt(),
            'title' => $asset->get('title'),
            'filename' => $asset->filename(),
            'extension' => $asset->extension(),
            'size' => $asset->get('size'),
            'is_image' => $asset->isImage(),
            'api_url' => url(trim((string) config('crom.api.route', 'api/crom'), '/').'/assets/'.rawurlencode($asset->path())),
        ];

        if ($asset->isImage()) {
            $data['width'] = $asset->get('width');
            $data['height'] = $asset->get('height');
            $data['focus'] = [
                'x' => $asset->get('focus_x'),
                'y' => $asset->get('focus_y'),
            ];
            $data['transforms'] = [
                'thumb' => $asset->manipulate(['width' => 200, 'height' => 200, 'fit' => 'crop']),
            ];
        }

        return $data;
    }

    public static function entryApiUrl(Entry $entry): string
    {
        $prefix = trim((string) config('crom.api.route', 'api/crom'), '/');

        return url($prefix.'/collections/'.$entry->collectionHandle().'/entries/'.$entry->id());
    }

    public static function termApiUrl(Term $term): string
    {
        $prefix = trim((string) config('crom.api.route', 'api/crom'), '/');

        return url($prefix.'/taxonomies/'.$term->taxonomyHandle().'/terms/'.$term->slug());
    }
}
