<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\Entry;
use Crom\Seo\SeoTags;
use Crom\Templates\TagCall;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;

/**
 * `{{ crom:seo }}`, `{{ crom:image ... }}`, `{{ crom:consent }}`,
 * `{{ crom:resource:products }}` (alias of `{{ resource:products }}`).
 */
class CromTag
{
    public function __construct(
        private readonly SeoTags $seo,
        private readonly ImageTag $image,
        private readonly ResourceTag $resource,
    ) {}

    public function __invoke(TagCall $tag): mixed
    {
        $method = (string) $tag->method();

        if ($method === 'resource' || str_starts_with($method, 'resource:')) {
            $handle = $method === 'resource' ? null : substr($method, strlen('resource:'));
            $node = $tag->node;
            $delegated = new TagCall(
                $tag->runtime,
                new \Crom\Templates\Nodes\TagNode('resource', $handle ?: null, $node->params, $node->body),
                $tag->context,
                $tag->params,
            );

            return ($this->resource)($delegated);
        }

        return match ($method) {
            'seo' => $this->seo->render($this->entry($tag)),
            'image' => ($this->image)($tag),
            'consent' => new HtmlString(View::make('crom::components.cookie-consent')->render()),
            default => $tag->fail('Unknown tag {{ crom:'.$tag->method().' }}'),
        };
    }

    private function entry(TagCall $tag): ?Entry
    {
        $entry = $tag->context->lookup('entry');

        return $entry instanceof Entry ? $entry : null;
    }
}
