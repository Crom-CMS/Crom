<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Sites\Sites;
use Crom\Templates\TagCall;
use Crom\View\CurrentPage;

/**
 * `{{ locales }}…{{ /locales }}` — language switcher for the current entry.
 * Each item: url, name, lang, handle, is_current, exists.
 */
class LocalesTag
{
    public function __construct(
        private readonly Sites $sites,
        private readonly CurrentPage $page,
    ) {}

    public function __invoke(TagCall $tag): mixed
    {
        $entry = $this->page->entry();
        $items = [];

        foreach ($this->sites->all() as $site) {
            $localization = $entry?->localization($site->handle());
            $exists = $localization !== null && $localization->published();
            $url = $exists
                ? $localization->absoluteUrl()
                : $site->absoluteUri('/');

            $items[] = [
                'handle' => $site->handle(),
                'name' => $site->name(),
                'lang' => $site->lang(),
                'locale' => $site->locale(),
                'url' => $url,
                'is_current' => $site->handle() === $this->sites->current()->handle(),
                'exists' => $exists,
            ];
        }

        return $tag->isPair() ? $tag->loop($items) : $items;
    }
}
