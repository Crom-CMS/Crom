<?php

declare(strict_types=1);

namespace Crom\Seo;

use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Resources\ResourceManager;
use Crom\Search\SearchManager;
use Crom\Seo\Health\ScanContext;
use Crom\Seo\SocialImage\SocialImageService;
use Crom\Seo\SocialImage\SocialImageTemplate;
use Crom\Sites\Sites;
use Crom\Support\Markdown;
use Crom\View\CurrentPage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Builds the <head> meta tags for a front-end page from the entry's SEO tab and the "seo" global.
 */
class SeoTags
{
    public function __construct(
        private readonly CurrentPage $page,
        private readonly GlobalRepository $globals,
        private readonly AssetRepository $assets,
    ) {}

    public function render(?Entry $entry = null): HtmlString
    {
        $meta = $this->meta($entry);
        $tags = ['<title>'.e($meta['title']).'</title>'];

        $named = [
            'description' => $meta['description'],
            'robots' => $meta['robots'],
            'google-site-verification' => $meta['verification']['google'],
            'msvalidate.01' => $meta['verification']['bing'],
        ];

        foreach ($named as $name => $content) {
            if ($content !== null && $content !== '') {
                $tags[] = '<meta name="'.$name.'" content="'.e($content).'">';
            }
        }

        if ($meta['canonical']) {
            $tags[] = '<link rel="canonical" href="'.e($meta['canonical']).'">';
        }

        foreach ($meta['hreflang'] ?? [] as $lang => $href) {
            if ($href) {
                $tags[] = '<link rel="alternate" hreflang="'.e($lang).'" href="'.e($href).'">';
            }
        }

        foreach ($meta['og'] as $property => $content) {
            if ($content !== null && $content !== '') {
                $tags[] = '<meta property="'.$property.'" content="'.e($content).'">';
            }
        }

        foreach ($meta['og_locale_alternates'] ?? [] as $locale) {
            if ($locale) {
                $tags[] = '<meta property="og:locale:alternate" content="'.e($locale).'">';
            }
        }

        foreach ($meta['twitter'] as $name => $content) {
            if ($content !== null && $content !== '') {
                $tags[] = '<meta name="'.$name.'" content="'.e($content).'">';
            }
        }

        if ($meta['theme_color']) {
            $tags[] = '<meta name="theme-color" content="'.e($meta['theme_color']).'">';
        }

        if ($meta['favicon']) {
            $tags[] = '<link rel="icon" href="'.e($meta['favicon']).'">';
        }

        $tags[] = '<link rel="manifest" href="'.e(url('/site.webmanifest')).'">';

        if ($meta['json_ld'] !== []) {
            // HEX_TAG / HEX_AMP prevent </script> breakout XSS inside the JSON-LD block.
            $tags[] = '<script type="application/ld+json">'.json_encode(
                $meta['json_ld'],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            ).'</script>';
        }

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * The resolved SEO values for a page (the current page when no entry is given).
     *
     * @return array{title: string, page_title: string, site_name: string, description: ?string, canonical: ?string,
     *     robots: ?string, image: ?Asset, image_url: ?string, verification: array{google: ?string, bing: ?string},
     *     og: array<string, ?string>, twitter: array<string, ?string>}
     */
    public function meta(?Entry $entry = null): array
    {
        $entry ??= $this->page->entry();
        $term = $entry ? null : $this->page->term();
        $override = (! $entry && ! $term) ? (array) $this->page->get('seo_override', []) : [];
        $seo = $this->globals->find('seo');
        $settings = $this->globals->find('settings');

        $siteName = $this->string($settings?->get('site_name'))
            ?? $this->string($seo?->get('site_name'))
            ?? (string) config('crom.site.name');
        $pageTitle = $this->string($entry?->get('seo.title'))
            ?? ($entry ? $entry->title() : ($term ? $term->title() : ($this->string($override['title'] ?? null) ?? '')));
        $isPlainHome = $entry?->url() === '/' && ! $this->string($entry->get('seo.title'));

        $title = $pageTitle === '' || $isPlainHome
            ? $siteName
            : strtr($this->pattern($seo), ['{title}' => $pageTitle, '{site_name}' => $siteName]);

        $description = $this->string($entry?->get('seo.description'))
            ?? $this->string($entry?->get('excerpt'))
            ?? $this->plainText($term?->get('content'))
            ?? $this->string($override['description'] ?? null)
            ?? $this->string($seo?->get('description'));
        $canonical = $this->string($entry?->get('seo.canonical'))
            ?? $entry?->absoluteUrl()
            ?? $term?->absoluteUrl()
            ?? $this->string($override['canonical'] ?? null);
        [$image, $imageUrl] = $this->resolveImage($entry, $seo, $override);
        $robots = $this->robots($entry, $seo);
        $dated = $entry?->collection()?->dated() && $entry->date();
        $twitterHandle = $this->twitterHandle($seo?->get('twitter_handle'));
        $currentSite = app(Sites::class)->current();
        $hreflang = $this->hreflang($entry);
        $ogLocale = str_replace('-', '_', $currentSite->locale());
        $favicon = $this->asset($settings?->get('favicon')) ?? $this->asset($seo?->get('favicon'));

        return [
            'title' => $title,
            'page_title' => $pageTitle === '' ? $siteName : $pageTitle,
            'site_name' => $siteName,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'image' => $image,
            'image_url' => $imageUrl,
            'hreflang' => $hreflang,
            'verification' => [
                'google' => $this->string($seo?->get('google_verification')),
                'bing' => $this->string($seo?->get('bing_verification')),
            ],
            'og' => [
                'og:type' => $dated ? 'article' : 'website',
                'og:site_name' => $siteName,
                'og:title' => $pageTitle === '' || $isPlainHome ? $siteName : $pageTitle,
                'og:description' => $description,
                'og:url' => $canonical,
                'og:locale' => $ogLocale,
                'og:image' => $imageUrl,
                'og:image:width' => $image ? $this->string($image->get('width')) : ($this->isGeneratedImageUrl($imageUrl) ? '1200' : null),
                'og:image:height' => $image ? $this->string($image->get('height')) : ($this->isGeneratedImageUrl($imageUrl) ? '630' : null),
                'og:image:alt' => $image ? $this->string($image->alt()) : ($pageTitle !== '' ? $pageTitle : null),
                'article:published_time' => $dated ? $entry->date()->toAtomString() : null,
                'article:modified_time' => $dated ? $entry->updatedAt()?->toAtomString() : null,
            ],
            'og_locale_alternates' => $this->ogLocaleAlternates($ogLocale),
            'twitter' => [
                'twitter:card' => $imageUrl ? 'summary_large_image' : 'summary',
                'twitter:site' => $twitterHandle,
                'twitter:title' => $pageTitle === '' || $isPlainHome ? $siteName : $pageTitle,
                'twitter:description' => $description,
                'twitter:image' => $imageUrl,
                'twitter:image:alt' => $image ? $this->string($image->alt()) : null,
            ],
            'theme_color' => $this->string($seo?->get('theme_color')),
            'favicon' => $favicon?->url(),
            'json_ld' => $this->jsonLd($entry, $seo, $settings, $siteName, $pageTitle, $description, $canonical, $imageUrl, $dated),
            'tracking_head' => $this->scanning() ? null : $this->string($seo?->get('tracking_head')),
            'tracking_body' => $this->scanning() ? null : $this->string($seo?->get('tracking_body')),
            'tracking_marketing_head' => $this->scanning() ? null : $this->string($seo?->get('tracking_marketing_head')),
            'tracking_marketing_body' => $this->scanning() ? null : $this->string($seo?->get('tracking_marketing_body')),
            'cookie_consent' => $this->scanning() ? false : (bool) $seo?->get('cookie_consent'),
            'cookie_message' => $this->string($seo?->get('cookie_message')) ?? __('We use cookies to improve your experience.'),
        ];
    }

    private function scanning(): bool
    {
        return app(ScanContext::class)->active();
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(?Entry $entry, ?GlobalSet $seo, ?GlobalSet $settings, string $siteName, string $pageTitle, ?string $description, ?string $canonical, ?string $imageUrl, bool $dated): array
    {
        $graph = [
            $this->organizationNode($seo, $settings, $siteName),
            $this->websiteNode($siteName),
        ];

        if ($entry && $canonical) {
            $graph[] = $dated
                ? array_filter([
                    '@type' => 'Article',
                    '@id' => $canonical.'#article',
                    'headline' => $pageTitle !== '' ? $pageTitle : $entry->title(),
                    'description' => $description,
                    'url' => $canonical,
                    'datePublished' => $entry->date()?->toAtomString(),
                    'dateModified' => $entry->updatedAt()?->toAtomString(),
                    'image' => $imageUrl,
                    'mainEntityOfPage' => $canonical,
                    'isPartOf' => ['@id' => url('/').'#website'],
                    'publisher' => ['@id' => url('/').'#organization'],
                ], fn ($v) => $v !== null && $v !== '')
                : array_filter([
                    '@type' => 'WebPage',
                    '@id' => $canonical.'#webpage',
                    'name' => $pageTitle !== '' ? $pageTitle : $siteName,
                    'description' => $description,
                    'url' => $canonical,
                    'image' => $imageUrl,
                    'isPartOf' => ['@id' => url('/').'#website'],
                ], fn ($v) => $v !== null && $v !== '');

            if ($crumbs = $this->breadcrumbList($entry)) {
                $graph[] = $crumbs;
            }

            if ($faq = $this->faqPage($entry, $canonical)) {
                $graph[] = $faq;
            }

            if ($custom = $this->customSchema($entry)) {
                $graph[] = $custom;
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter($graph)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationNode(?GlobalSet $seo, ?GlobalSet $settings, string $siteName): array
    {
        $type = $this->string($seo?->get('organization_type')) === 'LocalBusiness' ? 'LocalBusiness' : 'Organization';
        $logo = $this->asset($settings?->get('logo')) ?? $this->asset($seo?->get('logo'));

        $socialUrls = [];
        foreach ((array) ($settings?->get('social') ?? []) as $row) {
            if (is_array($row) && ($url = $this->string($row['url'] ?? null))) {
                $socialUrls[] = $url;
            }
        }
        $sameAs = array_values(array_unique(array_filter(array_merge(
            $socialUrls,
            array_map(
                fn ($v) => $this->string($v),
                is_array($seo?->get('same_as')) ? $seo->get('same_as') : []
            )
        ))));

        $hours = array_values(array_filter(array_map(
            fn ($v) => $this->string($v),
            is_array($seo?->get('opening_hours')) ? $seo->get('opening_hours') : []
        )));

        $phone = $this->string($settings?->get('phone')) ?? $this->string($seo?->get('phone'));
        $address = $this->string($settings?->get('address')) ?? $this->string($seo?->get('address'));

        return array_filter([
            '@type' => $type,
            '@id' => url('/').'#organization',
            'name' => $siteName,
            'url' => url('/'),
            'logo' => $logo ? $this->absolute($logo->url()) : null,
            'telephone' => $phone,
            'address' => $address
                ? ['@type' => 'PostalAddress', 'streetAddress' => $address]
                : null,
            'openingHours' => $hours !== [] ? $hours : null,
            'sameAs' => $sameAs !== [] ? $sameAs : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @return array<string, mixed>
     */
    private function websiteNode(string $siteName): array
    {
        $node = [
            '@type' => 'WebSite',
            '@id' => url('/').'#website',
            'name' => $siteName,
            'url' => url('/'),
            'publisher' => ['@id' => url('/').'#organization'],
        ];

        if (app(SearchManager::class)->enabled()) {
            $node['potentialAction'] = [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => url('/search').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ];
        }

        return $node;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function breadcrumbList(Entry $entry): ?array
    {
        $chain = [];
        $current = $entry;
        $guard = 0;

        while ($current && $guard++ < 50) {
            array_unshift($chain, $current);
            $current = $current->parentEntry();
        }

        if (count($chain) < 2) {
            return null;
        }

        $items = [];

        foreach ($chain as $i => $crumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb->title(),
                'item' => $crumb->absoluteUrl(),
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function faqPage(Entry $entry, string $canonical): ?array
    {
        $entities = [];

        foreach ((array) $entry->get('blocks') as $block) {
            if (! is_array($block) || ($block['type'] ?? null) !== 'faq') {
                continue;
            }

            foreach ((array) ($block['items'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $question = $this->string($item['question'] ?? null);
                $answer = $this->string($item['answer'] ?? null);

                if ($question === null || $answer === null) {
                    continue;
                }

                $entities[] = [
                    '@type' => 'Question',
                    'name' => $question,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
                ];
            }
        }

        if ($entities === []) {
            return null;
        }

        return [
            '@type' => 'FAQPage',
            '@id' => $canonical.'#faq',
            'mainEntity' => $entities,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function customSchema(Entry $entry): ?array
    {
        $raw = $this->string($entry->get('seo.schema'));

        if ($raw === null) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, string>
     */
    private function hreflang(?Entry $entry): array
    {
        $sites = app(Sites::class);

        if (! $sites->enabled() || ! $entry) {
            return [];
        }

        $links = [];
        $default = null;

        foreach ($sites->all() as $site) {
            $localization = $entry->localization($site->handle());

            if (! $localization?->published() || ! $localization->absoluteUrl()) {
                continue;
            }

            $links[$site->lang()] = $localization->absoluteUrl();
            $default ??= $localization->absoluteUrl();
        }

        if ($default) {
            $links['x-default'] = $default;
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    private function ogLocaleAlternates(string $current): array
    {
        $alts = [];

        foreach (app(Sites::class)->all() as $site) {
            $locale = str_replace('-', '_', $site->locale());

            if ($locale !== $current) {
                $alts[] = $locale;
            }
        }

        return array_values(array_unique($alts));
    }

    private function pattern(?GlobalSet $seo): string
    {
        $pattern = $this->string($seo?->get('title_pattern')) ?? (string) config('crom.seo.title_pattern', '{title} | {site_name}');

        return str_contains($pattern, '{title}') ? $pattern : '{title}';
    }

    private function robots(?Entry $entry, ?GlobalSet $seo): ?string
    {
        $noindex = (bool) $seo?->get('noindex_site') || (bool) $entry?->get('seo.noindex');
        $nofollow = (bool) $seo?->get('noindex_site') || (bool) $entry?->get('seo.nofollow');

        $directives = array_keys(array_filter(['noindex' => $noindex, 'nofollow' => $nofollow]));

        return $directives === [] ? null : implode(', ', $directives);
    }

    private function asset(mixed $value): ?Asset
    {
        $value = is_array($value) ? ($value[0] ?? null) : $value;

        if ($value instanceof Asset) {
            return $value;
        }

        return is_string($value) && $value !== '' ? $this->assets->find($value) : null;
    }

    /**
     * Resolve og/twitter image from the configured fallback order.
     *
     * @param  array<string, mixed>  $override
     * @return array{0: ?Asset, 1: ?string}
     */
    private function resolveImage(?Entry $entry, ?GlobalSet $seo, array $override): array
    {
        $order = app(SocialImageTemplate::class)->imageOrder();
        $defaultAsset = $this->asset($seo?->get('image'));

        foreach ($order as $source) {
            if ($source === 'seo_image') {
                $asset = $this->asset($entry?->get('seo.image'))
                    ?? $this->asset($override['image'] ?? null);
                if ($asset) {
                    return [$asset, $this->absolute($asset->url())];
                }
            }

            if ($source === 'featured' && $entry) {
                $asset = $this->firstImageField($entry);
                if ($asset) {
                    return [$asset, $this->absolute($asset->url())];
                }
            }

            if ($source === 'generated') {
                $url = $this->generatedImageUrl($entry, $override);
                if ($url) {
                    return [null, $url];
                }
            }

            if ($source === 'default' && $defaultAsset) {
                return [$defaultAsset, $this->absolute($defaultAsset->url())];
            }
        }

        return [null, null];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function generatedImageUrl(?Entry $entry, array $override): ?string
    {
        $service = app(SocialImageService::class);
        if (! $service->enabled()) {
            return null;
        }

        if ($entry) {
            return $this->absolute($service->entryUrl($entry));
        }

        $term = $this->page->term();
        if ($term) {
            return $this->absolute($service->termUrl($term));
        }

        $resourceHandle = $override['resource'] ?? $this->page->get('resource_handle');
        $resourceId = $override['resource_id'] ?? $this->page->get('resource_id');
        if (is_string($resourceHandle) && $resourceId !== null) {
            $resource = app(ResourceManager::class)->find($resourceHandle);
            $model = $resource?->find($resourceId);
            if ($resource && $model && $resource->route()) {
                return $this->absolute($service->resourceUrl($resource, $model));
            }
        }

        return null;
    }

    private function isGeneratedImageUrl(?string $url): bool
    {
        return is_string($url) && str_contains($url, '/!/crom/og/');
    }

    /**
     * The first image in the entry's own asset fields (e.g. a featured image).
     */
    private function firstImageField(Entry $entry): ?Asset
    {
        foreach ($entry->blueprint()->fields() as $field) {
            if ($field->type() !== 'assets' || str_starts_with($field->handle(), 'seo.')) {
                continue;
            }

            foreach ((array) $entry->get($field->handle()) as $path) {
                $asset = $this->asset($path);

                if ($asset?->isImage()) {
                    return $asset;
                }
            }
        }

        return null;
    }

    private function absolute(string $url): string
    {
        if (Str::startsWith($url, ['http://', 'https://', '//'])) {
            return $url;
        }

        return rtrim((string) (config('crom.site.url') ?: url('/')), '/').'/'.ltrim($url, '/');
    }

    private function twitterHandle(mixed $value): ?string
    {
        $handle = $this->string($value);

        return $handle === null ? null : '@'.ltrim($handle, '@');
    }

    /**
     * The first 160 characters of Markdown as plain text.
     */
    private function plainText(mixed $markdown): ?string
    {
        $text = $this->string($markdown);

        if ($text === null) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags(app(Markdown::class)->toHtml($text))));

        return $text === '' ? null : Str::limit(html_entity_decode($text, ENT_QUOTES | ENT_HTML5), 160);
    }

    private function string(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
