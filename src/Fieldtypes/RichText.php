<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Illuminate\Support\HtmlString;

/**
 * HTML rich text edited with a contenteditable toolbar (no TipTap dependency).
 * Stored HTML is sanitised on process and augment.
 */
class RichText extends Fieldtype
{
    protected static string $handle = 'rich_text';

    private const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><s><h2><h3><ul><ol><li><a><blockquote><code><pre>';

    public static function title(): string
    {
        return 'Rich text';
    }

    public static function description(): string
    {
        return 'Formatted HTML with a simple toolbar.';
    }

    public function configFields(): array
    {
        return [
            'buttons' => [
                'type' => 'list',
                'display' => 'Toolbar buttons',
                'instructions' => 'Leave empty for the default set.',
                'choices' => [
                    'bold' => 'Bold',
                    'italic' => 'Italic',
                    'underline' => 'Underline',
                    'strike' => 'Strike',
                    'h2' => 'Heading 2',
                    'h3' => 'Heading 3',
                    'ul' => 'Bullet list',
                    'ol' => 'Numbered list',
                    'blockquote' => 'Quote',
                    'link' => 'Link',
                    'code' => 'Code',
                ],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function buttons(): array
    {
        $buttons = array_values(array_filter(array_map('strval', (array) $this->config('buttons', []))));

        return $buttons !== [] ? $buttons : ['bold', 'italic', 'underline', 'h2', 'h3', 'ul', 'ol', 'blockquote', 'link'];
    }

    public function rules(): array
    {
        return ['nullable', 'string'];
    }

    public function process(mixed $value): mixed
    {
        if (! is_string($value) || trim(strip_tags($value)) === '') {
            return null;
        }

        return $this->sanitize($value);
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? $value : '';
    }

    public function augment(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return new HtmlString($this->sanitize($value));
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \Crom\GraphQL\Types\MarkdownType::make($types, 'RichText');
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $html = $this->augment($value);

        return [
            'html' => $html instanceof HtmlString ? (string) $html->toHtml() : (string) $html,
            'raw' => $value,
        ];
    }

    private function sanitize(string $html): string
    {
        $html = strip_tags($html, self::ALLOWED_TAGS);
        $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace_callback('/<a\s+([^>]+)>/i', function (array $m) {
            $attrs = $m[1];
            if (! preg_match('/href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $href)) {
                return '<a>';
            }
            $url = $href[2] !== '' ? $href[2] : ($href[3] !== '' ? $href[3] : $href[4]);
            if (preg_match('#^\s*javascript:#i', $url)) {
                return '<a>';
            }

            return '<a href="'.e($url).'" rel="noopener noreferrer">';
        }, $html) ?? $html;

        return trim($html);
    }
}
