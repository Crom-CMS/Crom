<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * `{{ partial:header title="Hi" }}` or `{{ partial src="cards/post" }}`.
 *
 * Looks for `partials/{name}` first, then `{name}`. The partial sees the current
 * variables plus its parameters; a pair's rendered body is available as `slot`.
 */
class PartialTag
{
    public function __invoke(TagCall $tag): string
    {
        $name = $tag->method() ?? $tag->string('src');

        if ($name === '') {
            $tag->fail('{{ partial }} needs a name, e.g. {{ partial:header }}');
        }

        $view = $this->resolve($tag, $name);
        $scope = array_diff_key($tag->params, ['src' => true]);

        if ($tag->isPair()) {
            $scope['slot'] = new HtmlString($tag->parse());
        }

        return $tag->runtime->renderView($view, $tag->context, $scope);
    }

    private function resolve(TagCall $tag, string $name): string
    {
        $name = str_replace('/', '.', trim($name, '/'));

        foreach (['partials.'.$name, $name] as $candidate) {
            if ($tag->runtime->viewExists($candidate)) {
                return $candidate;
            }
        }

        $tag->fail('Partial "'.$name.'" not found (looked for partials/'.$name.' and '.$name.')');
    }
}
