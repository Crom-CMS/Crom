<?php

declare(strict_types=1);

namespace Crom\Seo\SocialImage;

use Crom\Contracts\GlobalRepository;

/**
 * Resolved OG image template settings from the seo global (+ per-collection overrides).
 *
 * @phpstan-type Template array{
 *     background_color: string,
 *     background_image: ?string,
 *     logo: ?string,
 *     title_size: int,
 *     title_color: string,
 *     padding: int,
 *     show_entry_image: bool,
 * }
 */
final class SocialImageTemplate
{
    public function __construct(private readonly GlobalRepository $globals) {}

    public function enabled(): bool
    {
        $seo = $this->globals->find('seo');

        return (bool) ($seo?->get('og_enabled') ?? true);
    }

    /**
     * Ordered image sources used for og:image / twitter:image.
     *
     * @return list<string> seo_image|featured|generated|default
     */
    public function imageOrder(): array
    {
        $seo = $this->globals->find('seo');
        $raw = $seo?->get('og_image_order')
            ?? config('crom.seo.og_image_order', ['seo_image', 'featured', 'generated', 'default']);

        if (is_string($raw)) {
            $raw = preg_split('/\s*,\s*/', $raw) ?: [];
        }

        $allowed = ['seo_image', 'featured', 'generated', 'default'];
        $order = [];
        foreach ((array) $raw as $item) {
            $item = strtolower(trim((string) $item));
            if (in_array($item, $allowed, true) && ! in_array($item, $order, true)) {
                $order[] = $item;
            }
        }

        return $order !== [] ? $order : $allowed;
    }

    /**
     * @return Template
     */
    public function forCollection(?string $collection): array
    {
        $defaults = $this->defaults();
        if ($collection === null || $collection === '') {
            return $defaults;
        }

        $seo = $this->globals->find('seo');
        $rows = $seo?->get('og_collections');
        if (! is_array($rows)) {
            return $defaults;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $handle = (string) ($row['collection'] ?? '');
            if ($handle !== $collection) {
                continue;
            }

            return $this->merge($defaults, $row);
        }

        return $defaults;
    }

    /**
     * Fingerprint of template settings used for cache invalidation.
     */
    public function fingerprint(?string $collection = null): string
    {
        return sha1(json_encode($this->forCollection($collection), JSON_THROW_ON_ERROR));
    }

    /**
     * @return Template
     */
    private function defaults(): array
    {
        $seo = $this->globals->find('seo');
        $config = (array) config('crom.seo.og', []);

        return [
            'background_color' => $this->color($seo?->get('og_background_color') ?? $config['background_color'] ?? '#0f172a'),
            'background_image' => $this->assetPath($seo?->get('og_background_image')),
            'logo' => $this->assetPath($seo?->get('og_logo') ?? $seo?->get('logo')),
            'title_size' => max(24, min(96, (int) ($seo?->get('og_title_size') ?? $config['title_size'] ?? 56))),
            'title_color' => $this->color($seo?->get('og_title_color') ?? $config['title_color'] ?? '#ffffff'),
            'padding' => max(24, min(160, (int) ($seo?->get('og_padding') ?? $config['padding'] ?? 64))),
            'show_entry_image' => (bool) ($seo?->get('og_show_entry_image') ?? $config['show_entry_image'] ?? true),
        ];
    }

    /**
     * @param  Template  $defaults
     * @param  array<string, mixed>  $row
     * @return Template
     */
    private function merge(array $defaults, array $row): array
    {
        return [
            'background_color' => array_key_exists('background_color', $row) && $row['background_color']
                ? $this->color($row['background_color'])
                : $defaults['background_color'],
            'background_image' => array_key_exists('background_image', $row)
                ? $this->assetPath($row['background_image'])
                : $defaults['background_image'],
            'logo' => array_key_exists('logo', $row)
                ? $this->assetPath($row['logo'])
                : $defaults['logo'],
            'title_size' => array_key_exists('title_size', $row) && is_numeric($row['title_size'])
                ? max(24, min(96, (int) $row['title_size']))
                : $defaults['title_size'],
            'title_color' => array_key_exists('title_color', $row) && $row['title_color']
                ? $this->color($row['title_color'])
                : $defaults['title_color'],
            'padding' => array_key_exists('padding', $row) && is_numeric($row['padding'])
                ? max(24, min(160, (int) $row['padding']))
                : $defaults['padding'],
            'show_entry_image' => array_key_exists('show_entry_image', $row)
                ? (bool) $row['show_entry_image']
                : $defaults['show_entry_image'],
        ];
    }

    private function color(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
            if (strlen($value) === 4) {
                return sprintf('#%1$s%1$s%2$s%2$s%3$s%3$s', $value[1], $value[2], $value[3]);
            }

            return strtolower($value);
        }

        return '#0f172a';
    }

    private function assetPath(mixed $value): ?string
    {
        $value = is_array($value) ? ($value[0] ?? null) : $value;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
