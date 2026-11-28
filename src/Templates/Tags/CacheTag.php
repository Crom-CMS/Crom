<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

/**
 * Cache a template fragment: `{{ cache key="home-nav" for="3600" }}...{{ /cache }}`.
 */
class CacheTag
{
    public function __invoke(TagCall $tag): mixed
    {
        if (! $tag->isPair()) {
            $tag->fail('{{ cache }} must wrap content, e.g. {{ cache key="x" }}...{{ /cache }}');
        }

        $key = $tag->string('key', '');
        if ($key === '' || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
            $tag->fail('{{ cache }} needs a safe key="..."');
        }

        $seconds = max(1, (int) ($tag->param('for') ?? $tag->param('seconds') ?? 3600));
        $cacheKey = 'crom.template.'.$key;

        $html = Cache::remember($cacheKey, $seconds, fn () => $tag->parse());

        return new HtmlString(is_string($html) ? $html : (string) $html);
    }
}
