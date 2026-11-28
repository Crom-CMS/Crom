<?php

declare(strict_types=1);

use Crom\Contracts\FormRepository;
use Crom\Facades\Crom;
use Crom\Forms\FormView;
use Crom\Navigation\Nav;
use Crom\Navigation\NavItem;
use Illuminate\Support\Collection;

if (! function_exists('crom_global')) {
    /**
     * A global set's template values, or one value from it.
     */
    function crom_global(string $handle, ?string $key = null, mixed $default = null): mixed
    {
        $global = Crom::global($handle);

        if (! $global) {
            return $default;
        }

        return $key === null ? $global->augmented() : ($global->augmented()->get($key) ?? $default);
    }
}

if (! function_exists('crom_nav')) {
    /**
     * Items of a menu, or else the navigation tree of a collection (published entries only).
     * Depth defaults to the whole menu, or one level for a collection.
     *
     * @return Collection<int, NavItem>
     */
    function crom_nav(string $handle, ?int $depth = null, bool $includeHome = true): Collection
    {
        return app(Nav::class)->for($handle, $depth, null, $includeHome);
    }
}

if (! function_exists('crom_form')) {
    /**
     * A form ready to render: ->render() for the default markup, or ->open(), ->fields(),
     * ->errors(), ->success() and ->close() for custom markup. Null if the form does not exist.
     */
    function crom_form(string $handle): ?FormView
    {
        $form = app(FormRepository::class)->find($handle);

        return $form ? new FormView($form) : null;
    }
}

if (! function_exists('crom_image')) {
    /**
     * Transformed image URL (or original if params are empty / asset missing).
     *
     * @param  \Crom\Content\Asset|string|null  $asset
     * @param  array<string, mixed>  $params
     */
    function crom_image(\Crom\Content\Asset|string|null $asset, array $params = []): string
    {
        if ($asset === null || $asset === '') {
            return '';
        }

        return app(\Crom\Imaging\ImageGenerator::class)->url($asset, $params);
    }
}

if (! function_exists('crom_locales')) {
    /**
     * Locale switcher rows for the current entry (url, name, lang, is_current, exists).
     *
     * @return list<array{handle: string, name: string, lang: string, locale: string, url: ?string, is_current: bool, exists: bool}>
     */
    function crom_locales(): array
    {
        $sites = app(\Crom\Sites\Sites::class);
        $entry = app(\Crom\View\CurrentPage::class)->entry();
        $items = [];

        foreach ($sites->all() as $site) {
            $localization = $entry?->localization($site->handle());
            $exists = $localization !== null && $localization->published();
            $items[] = [
                'handle' => $site->handle(),
                'name' => $site->name(),
                'lang' => $site->lang(),
                'locale' => $site->locale(),
                'url' => $exists ? $localization->absoluteUrl() : $site->absoluteUri('/'),
                'is_current' => $site->handle() === $sites->current()->handle(),
                'exists' => $exists,
            ];
        }

        return $items;
    }
}

if (! function_exists('crom_blocks')) {
    /**
     * Render page_builder blocks (theme partials/blocks/{type}, then package fallbacks).
     *
     * @param  iterable<int, array<string, mixed>>|null  $blocks
     */
    function crom_blocks(?iterable $blocks): \Illuminate\Support\HtmlString
    {
        return app(\Crom\View\PageBuilderRenderer::class)->render($blocks ?? []);
    }
}
