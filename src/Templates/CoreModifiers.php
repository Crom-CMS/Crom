<?php

declare(strict_types=1);

namespace Crom\Templates;

use Crom\Fieldtypes\Option;
use Crom\Support\Markdown;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

/**
 * The built-in template modifiers. Each receives the value and the argument list.
 */
final class CoreModifiers
{
    public static function register(ModifierRegistry $registry, Markdown $markdown): void
    {
        $text = fn (mixed $value): string => self::text($value);

        $modifiers = [
            // Output
            'raw' => fn ($v) => $v instanceof Htmlable ? $v : new HtmlString(Runtime::stringify($v)),
            'escape' => fn ($v) => $text($v),
            'markdown' => fn ($v) => new HtmlString($markdown->toHtml($text($v))),
            'nl2br' => fn ($v) => new HtmlString(nl2br(e($text($v)), false)),
            'strip_tags' => fn ($v) => strip_tags($text($v)),
            'json' => fn ($v) => json_encode(self::plain($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'url_encode' => fn ($v) => rawurlencode($text($v)),

            // Strings
            'upper' => fn ($v) => mb_strtoupper($text($v)),
            'lower' => fn ($v) => mb_strtolower($text($v)),
            'title' => fn ($v) => Str::title($text($v)),
            'ucfirst' => fn ($v) => Str::ucfirst($text($v)),
            'slugify' => fn ($v) => Str::slug($text($v)),
            'trim' => fn ($v) => trim($text($v)),
            'replace' => fn ($v, $a) => str_replace(Runtime::stringify($a[0] ?? ''), Runtime::stringify($a[1] ?? ''), $text($v)),
            'truncate' => fn ($v, $a) => Str::limit($text($v), (int) ($a[0] ?? 100), (string) ($a[1] ?? '…')),
            'excerpt' => fn ($v, $a) => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($text($v)))), (int) ($a[0] ?? 160), (string) ($a[1] ?? '…')),
            'word_count' => fn ($v) => str_word_count(strip_tags($text($v))),
            'reading_time' => fn ($v, $a) => max(1, (int) ceil(str_word_count(strip_tags($text($v))) / max(1, (int) ($a[0] ?? 200)))),
            'read_time' => fn ($v, $a) => max(1, (int) ceil(str_word_count(strip_tags($text($v))) / max(1, (int) ($a[0] ?? 200)))),
            'toc' => fn ($v) => self::toc($text($v)),
            'currency' => fn ($v, $a) => self::currency($v, $a),
            'plural' => fn ($v, $a) => Str::plural($text($v), (int) ($a[0] ?? 2)),
            'singular' => fn ($v) => Str::singular($text($v)),
            'starts_with' => fn ($v, $a) => str_starts_with($text($v), Runtime::stringify($a[0] ?? '')),
            'ends_with' => fn ($v, $a) => str_ends_with($text($v), Runtime::stringify($a[0] ?? '')),
            'append' => fn ($v, $a) => $text($v).Runtime::stringify($a[0] ?? ''),
            'prepend' => fn ($v, $a) => Runtime::stringify($a[0] ?? '').$text($v),
            'pad' => fn ($v, $a) => str_pad($text($v), (int) ($a[0] ?? 0), Runtime::stringify($a[1] ?? ' '), (int) ($a[2] ?? STR_PAD_RIGHT)),
            'split' => fn ($v, $a) => array_values(array_filter(explode(Runtime::stringify($a[0] ?? ','), $text($v)), fn ($s) => $s !== '')),
            'ensure_left' => fn ($v, $a) => str_starts_with($text($v), $p = Runtime::stringify($a[0] ?? '')) ? $text($v) : $p.$text($v),
            'ensure_right' => fn ($v, $a) => str_ends_with($text($v), $p = Runtime::stringify($a[0] ?? '')) ? $text($v) : $text($v).$p,

            // Lists
            'count' => fn ($v) => self::count($v),
            'length' => fn ($v) => is_string($v) ? mb_strlen($v) : self::count($v),
            'first' => fn ($v) => is_string($v) ? mb_substr($v, 0, 1) : self::list($v)->first(),
            'last' => fn ($v) => is_string($v) ? mb_substr($v, -1) : self::list($v)->last(),
            'limit' => fn ($v, $a) => self::list($v)->take((int) ($a[0] ?? 1))->values(),
            'offset' => fn ($v, $a) => self::list($v)->slice((int) ($a[0] ?? 0))->values(),
            'reverse' => fn ($v) => is_string($v) ? implode('', array_reverse(mb_str_split($v))) : self::list($v)->reverse()->values(),
            'sort' => fn ($v, $a) => self::sort($v, $a),
            'unique' => fn ($v) => self::list($v)->unique()->values(),
            'pluck' => fn ($v, $a) => self::list($v)->map(fn ($item) => data_get($item, Runtime::stringify($a[0] ?? '')))->values(),
            'where' => fn ($v, $a) => self::list($v)->filter(fn ($item) => Runtime::equals(data_get($item, Runtime::stringify($a[0] ?? '')), $a[1] ?? true))->values(),
            'join' => fn ($v, $a) => self::list($v)->map(fn ($item) => Runtime::stringify($item))->implode(Runtime::stringify($a[0] ?? ', ')),
            'contains' => fn ($v, $a) => is_string($v) ? str_contains($v, Runtime::stringify($a[0] ?? '')) : self::list($v)->contains(fn ($item) => Runtime::equals($item, $a[0] ?? null)),
            'sum' => fn ($v, $a) => self::list($v)->sum(fn ($item) => Runtime::number(isset($a[0]) ? data_get($item, Runtime::stringify($a[0])) : $item)),
            'is_empty' => fn ($v) => ! Runtime::truthy($v),
            'chunk' => fn ($v, $a) => self::list($v)->chunk(max(1, (int) ($a[0] ?? 1)))->map->values()->values(),
            'shuffle' => fn ($v) => self::list($v)->shuffle()->values(),
            'group_by' => fn ($v, $a) => self::list($v)->groupBy(fn ($item) => Runtime::stringify(data_get($item, Runtime::stringify($a[0] ?? ''))))->map->values(),
            'flatten' => fn ($v) => self::list($v)->flatten()->values(),
            'keys' => fn ($v) => array_keys(is_array($v) ? $v : self::list($v)->all()),
            'values' => fn ($v) => array_values(is_array($v) ? $v : self::list($v)->all()),

            // Numbers
            'round' => fn ($v, $a) => round(Runtime::number($v), (int) ($a[0] ?? 0)),
            'floor' => fn ($v) => (int) floor(Runtime::number($v)),
            'ceil' => fn ($v) => (int) ceil(Runtime::number($v)),
            'abs' => fn ($v) => abs(Runtime::number($v)),
            'number_format' => fn ($v, $a) => number_format(Runtime::number($v), (int) ($a[0] ?? 0), (string) ($a[1] ?? '.'), (string) ($a[2] ?? ',')),
            'int' => fn ($v) => (int) Runtime::number($v),
            'float' => fn ($v) => (float) Runtime::number($v),
            'bool' => fn ($v) => Runtime::truthy($v),
            'money' => fn ($v, $a) => (Runtime::stringify($a[1] ?? '') !== '' ? Runtime::stringify($a[1]) : '').number_format(Runtime::number($v), (int) ($a[0] ?? 2), '.', ','),

            // Dates
            'date' => fn ($v, $a) => self::date($v)?->translatedFormat((string) ($a[0] ?? 'F j, Y')),
            'iso' => fn ($v) => self::date($v)?->toIso8601String(),
            'relative' => fn ($v) => self::date($v)?->diffForHumans(),
            'ago' => fn ($v) => self::date($v)?->diffForHumans(),
            'timestamp' => fn ($v) => self::date($v)?->getTimestamp(),
            'add_days' => fn ($v, $a) => self::date($v)?->copy()->addDays((int) ($a[0] ?? 0)),
            'sub_days' => fn ($v, $a) => self::date($v)?->copy()->subDays((int) ($a[0] ?? 0)),
            'is_past' => fn ($v) => ($d = self::date($v)) ? $d->isPast() : false,
            'is_future' => fn ($v) => ($d = self::date($v)) ? $d->isFuture() : false,
            'days_ago' => fn ($v) => ($d = self::date($v)) ? (int) abs($d->diffInDays(Carbon::now())) : null,

            'trans' => fn ($v) => __($text($v)),
            'localize' => function ($v, $a) {
                $site = Runtime::stringify($a[0] ?? '');
                if ($site === '' || ! $v instanceof \Crom\Content\Entry) {
                    return null;
                }

                return $v->localization($site);
            },

            // Fallbacks
            'default' => fn ($v, $a) => Runtime::isBlank($v) ? ($a[0] ?? null) : $v,
        ];

        foreach ($modifiers as $name => $modifier) {
            $registry->register($name, $modifier);
        }
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof Htmlable => $value->toHtml(),
            $value instanceof Option => (string) $value->value,
            default => Runtime::stringify($value),
        };
    }

    private static function list(mixed $value): Collection
    {
        return match (true) {
            $value instanceof Enumerable => collect($value->all()),
            is_iterable($value) => collect($value),
            $value === null || $value === '' => collect(),
            default => collect([$value]),
        };
    }

    private static function count(mixed $value): int
    {
        return match (true) {
            is_countable($value) => count($value),
            is_iterable($value) => iterator_count($value),
            Runtime::isBlank($value) => 0,
            default => 1,
        };
    }

    private static function sort(mixed $value, array $arguments): Collection
    {
        $key = isset($arguments[0]) ? Runtime::stringify($arguments[0]) : null;
        $descending = strtolower(Runtime::stringify($arguments[1] ?? 'asc')) === 'desc';
        $sorted = self::list($value)->sort(function ($a, $b) use ($key) {
            return Runtime::compare($key ? data_get($a, $key) : $a, $key ? data_get($b, $key) : $b);
        });

        return ($descending ? $sorted->reverse() : $sorted)->values();
    }

    private static function date(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        $value = Runtime::stringify($value);

        if ($value === '') {
            return null;
        }

        try {
            return is_numeric($value) ? Carbon::createFromTimestamp((int) $value) : Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Htmlable => $value->toHtml(),
            $value instanceof Enumerable => $value->map(fn ($item) => self::plain($item))->all(),
            is_array($value) => array_map(fn ($item) => self::plain($item), $value),
            $value instanceof \JsonSerializable => $value,
            is_object($value) && method_exists($value, 'toArray') => self::plain($value->toArray()),
            default => $value,
        };
    }

    /**
     * Build a table of contents and inject id attributes into headings.
     *
     * @return array{html: HtmlString, items: list<array{level: int, text: string, id: string}>}
     */
    private static function toc(string $html): array
    {
        $items = [];
        $used = [];

        $withIds = preg_replace_callback(
            '/<(h([2-4]))(\s[^>]*)?>(.*?)<\/\1>/is',
            function (array $m) use (&$items, &$used) {
                $level = (int) $m[2];
                $attrs = $m[3] ?? '';
                $inner = $m[4];
                $text = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $id = Str::slug($text) ?: 'section';
                $base = $id;
                $n = 2;
                while (isset($used[$id])) {
                    $id = $base.'-'.$n++;
                }
                $used[$id] = true;
                $items[] = ['level' => $level, 'text' => $text, 'id' => $id];

                if (preg_match('/\sid\s*=/i', $attrs)) {
                    return $m[0];
                }

                return '<'.$m[1].$attrs.' id="'.e($id).'">'.$inner.'</'.$m[1].'>';
            },
            $html
        ) ?? $html;

        return [
            'html' => new HtmlString($withIds),
            'items' => $items,
        ];
    }

    private static function currency(mixed $value, array $arguments): string
    {
        $amount = Runtime::number($value);
        $currency = strtoupper(Runtime::stringify($arguments[0] ?? 'USD') ?: 'USD');
        $decimals = (int) ($arguments[1] ?? 2);

        if (class_exists(\NumberFormatter::class)) {
            try {
                $formatter = new \NumberFormatter(app()->getLocale(), \NumberFormatter::CURRENCY);

                return $formatter->formatCurrency($amount, $currency) ?: number_format($amount, $decimals).' '.$currency;
            } catch (Throwable) {
                // fall through
            }
        }

        return number_format($amount, $decimals).' '.$currency;
    }
}
