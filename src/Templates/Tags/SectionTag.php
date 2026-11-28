<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * `{{ section:sidebar }} ... {{ /section:sidebar }}` stores content for `{{ yield:sidebar }}`
 * (and Blade's `@yield('sidebar')`) in the layout.
 */
class SectionTag
{
    public function __invoke(TagCall $tag): string
    {
        $name = $tag->method() ?? $tag->string('name');

        if ($name === '') {
            $tag->fail('{{ section }} needs a name, e.g. {{ section:sidebar }}');
        }

        $content = $tag->isPair() ? $tag->parse() : $tag->runtime->output($tag->param('value'));

        $tag->runtime->views()->startSection($name, new HtmlString($content));

        return '';
    }
}
