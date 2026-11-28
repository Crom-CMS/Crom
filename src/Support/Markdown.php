<?php

declare(strict_types=1);

namespace Crom\Support;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Renders Markdown to HTML with safe defaults (raw HTML escaped, unsafe links removed).
 */
class Markdown
{
    private ?GithubFlavoredMarkdownConverter $converter = null;

    public function __construct(private readonly string $htmlInput = 'escape') {}

    public function toHtml(string $markdown): string
    {
        $this->converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => in_array($this->htmlInput, ['escape', 'strip', 'allow'], true) ? $this->htmlInput : 'escape',
            'allow_unsafe_links' => false,
        ]);

        return trim($this->converter->convert($markdown)->getContent());
    }
}
