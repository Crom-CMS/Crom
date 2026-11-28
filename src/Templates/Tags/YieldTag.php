<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * `{{ yield:sidebar }}` prints a section; a pair's body (or `default="..."`) is the fallback.
 */
class YieldTag
{
    public function __invoke(TagCall $tag): string
    {
        $name = $tag->method() ?? $tag->string('name');

        if ($name === '') {
            $tag->fail('{{ yield }} needs a name, e.g. {{ yield:sidebar }}');
        }

        $default = $tag->isPair() ? $tag->parse() : $tag->runtime->output($tag->param('default'));

        return $tag->runtime->views()->yieldContent($name, new HtmlString($default));
    }
}
