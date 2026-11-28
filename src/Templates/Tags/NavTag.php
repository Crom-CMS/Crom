<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Navigation\Nav;
use Crom\Templates\TagCall;

/**
 * `{{ nav:main }} ... {{ *recursive children* }} ... {{ /nav:main }}`
 *
 * Reads the menu with that handle (content/navigation), or else the collection's pages.
 * Params: from (instead of the method), depth (default: the whole menu, or 1 for a collection),
 * include_home (collections only, default true), site (current by default; "fr" or "*").
 * Item variables: title, url, type, is_current, is_active, is_external, depth, children, has_children,
 * and the menu item's, entry's or term's fields.
 */
class NavTag
{
    public function __construct(private readonly Nav $nav) {}

    public function __invoke(TagCall $tag): mixed
    {
        $handle = $tag->method() ?? $tag->string('from');

        if ($handle === '') {
            $tag->fail('{{ nav }} needs a menu or collection, e.g. {{ nav:main }}');
        }

        $previous = null;

        if ($site = $tag->string('site')) {
            $sites = app(\Crom\Sites\Sites::class);
            $previous = $sites->current();

            if ($site !== '*') {
                $sites->setCurrentHandle($site);
            }
        }

        try {
            $currentUri = $tag->context->lookup('current_uri');

            $items = $this->nav->for(
                $handle,
                $tag->int('depth'),
                is_string($currentUri) ? $currentUri : null,
                $tag->bool('include_home', true),
            );

            return $tag->isPair() ? $tag->loop($items) : null;
        } finally {
            if ($previous) {
                app(\Crom\Sites\Sites::class)->setCurrent($previous);
            }
        }
    }
}
