<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\StaticCaching\NocacheManager;
use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * `{{ nocache }}…{{ /nocache }}` — content re-rendered on each request when the page is statically cached.
 */
class NocacheTag
{
    public function __construct(private readonly NocacheManager $nocache) {}

    public function __invoke(TagCall $tag): mixed
    {
        if (! $tag->isPair()) {
            $tag->fail('{{ nocache }} must wrap content, e.g. {{ nocache }}…{{ /nocache }}');
        }

        $nodes = $tag->node->body ?? [];
        $html = $this->nocache->cromRegion($nodes, $tag->context, $tag->runtime);

        return new HtmlString($html);
    }
}
