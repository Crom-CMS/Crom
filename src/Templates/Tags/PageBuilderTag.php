<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Crom\View\PageBuilderRenderer;

/**
 * `{{ page_builder:blocks }}` or `{{ page_builder field="blocks" }}` — render page_builder blocks.
 * A bare `{{ page_builder }}` is a variable (same rule as `{{ collection }}`).
 */
class PageBuilderTag
{
    public function __construct(private readonly PageBuilderRenderer $renderer) {}

    public function __invoke(TagCall $tag): string
    {
        $handle = $tag->method() ?? $tag->string('field', 'blocks');
        $blocks = $tag->param('blocks') ?? $tag->context->lookup($handle);

        if ($blocks === null || $blocks === '') {
            return '';
        }

        return (string) $this->renderer->render(
            is_iterable($blocks) ? $blocks : [],
            $tag->runtime,
            $tag->context,
        );
    }
}
