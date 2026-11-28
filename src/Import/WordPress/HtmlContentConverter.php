<?php

declare(strict_types=1);

namespace Crom\Import\WordPress;

/**
 * Converts Gutenberg/HTML post content to Crom rich_text (HTML) or Markdown.
 */
final class HtmlContentConverter
{
    public function convert(string $html, string $format = 'rich_text'): string
    {
        $html = $this->stripComments($html);
        $html = $this->unwrapBlocks($html);
        $html = trim($html);

        if ($format === 'markdown') {
            return $this->toMarkdown($html);
        }

        return $html;
    }

    private function stripComments(string $html): string
    {
        return (string) preg_replace('/<!--.*?-->/s', '', $html);
    }

    private function unwrapBlocks(string $html): string
    {
        // Gutenberg block comments already stripped; normalise wp:paragraph wrappers left as HTML.
        return $html;
    }

    private function toMarkdown(string $html): string
    {
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</p>\s*<p[^>]*>#i', "\n\n", $html) ?? $html;
        $html = preg_replace_callback('#<h([1-6])[^>]*>(.*?)</h\1>#is', static function (array $m): string {
            return str_repeat('#', (int) $m[1]).' '.trim(strip_tags($m[2]))."\n\n";
        }, $html) ?? $html;
        $html = preg_replace('#<(strong|b)[^>]*>(.*?)</\1>#is', '**$2**', $html) ?? $html;
        $html = preg_replace('#<(em|i)[^>]*>(.*?)</\1>#is', '*$2*', $html) ?? $html;
        $html = preg_replace('#<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '[$2]($1)', $html) ?? $html;
        $html = preg_replace('#<img[^>]+src=["\']([^"\']+)["\'][^>]*/?>#is', '![]($1)', $html) ?? $html;
        $html = preg_replace('#<li[^>]*>(.*?)</li>#is', "- $1\n", $html) ?? $html;
        $html = preg_replace('#</?(ul|ol|p|div|span|figure|figcaption)[^>]*>#i', '', $html) ?? $html;

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
