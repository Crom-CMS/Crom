<?php

declare(strict_types=1);

namespace Crom\Blueprints;

/**
 * Field definitions of the SEO tab injected into every collection blueprint.
 */
final class SeoFields
{
    public const CHANGEFREQ = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    /**
     * @return array<string, array>
     */
    public static function entry(): array
    {
        $priorities = [];

        foreach (range(10, 1) as $step) {
            $value = number_format($step / 10, 1);
            $priorities[$value] = $value;
        }

        return [
            'seo.title' => [
                'type' => 'text',
                'display' => __('Meta title'),
                'instructions' => __('Leave empty to use the site title pattern.'),
                'counter' => 60,
            ],
            'seo.description' => [
                'type' => 'textarea',
                'display' => __('Meta description'),
                'counter' => 160,
            ],
            'seo.canonical' => [
                'type' => 'text',
                'input_type' => 'url',
                'display' => __('Canonical URL'),
                'instructions' => __('Leave empty to use this page\'s own URL.'),
            ],
            'seo.image' => [
                'type' => 'assets',
                'display' => __('Social image'),
                'max_files' => 1,
            ],
            'seo.noindex' => ['type' => 'toggle', 'display' => __('Hide from search engines (noindex)'), 'width' => 50],
            'seo.nofollow' => ['type' => 'toggle', 'display' => __('Don\'t follow links (nofollow)'), 'width' => 50],
            'seo.sitemap_exclude' => ['type' => 'toggle', 'display' => __('Exclude from sitemap')],
            'seo.changefreq' => [
                'type' => 'select',
                'display' => __('Change frequency'),
                'options' => array_combine(self::CHANGEFREQ, self::CHANGEFREQ),
                'placeholder' => __('Default'),
                'width' => 50,
            ],
            'seo.priority' => [
                'type' => 'select',
                'display' => __('Sitemap priority'),
                'options' => $priorities,
                'placeholder' => __('Default'),
                'width' => 50,
            ],
            'seo.schema' => [
                'type' => 'code',
                'display' => __('Custom JSON-LD'),
                'instructions' => __('Optional JSON object merged into the page schema (validated on save).'),
                'mode' => 'javascript',
                'validate' => ['nullable', 'json'],
            ],
        ];
    }
}
