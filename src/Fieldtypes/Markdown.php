<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Support\Markdown as MarkdownRenderer;
use Illuminate\Support\HtmlString;

/**
 * Markdown text, augmented to safe HTML.
 */
class Markdown extends Fieldtype
{
    protected static string $handle = 'markdown';

    public function __construct(private readonly MarkdownRenderer $markdown) {}

    public static function description(): string
    {
        return 'Rich text written in Markdown, with a toolbar and preview.';
    }

    public function configFields(): array
    {
        return [
            'rows' => ['type' => 'integer', 'instructions' => 'Visible rows of the editor (default 12).'],
        ];
    }

    public function rules(): array
    {
        return ['string'];
    }

    public function process(mixed $value): mixed
    {
        $value = is_string($value) ? rtrim(str_replace("\r\n", "\n", $value)) : null;

        return $value === '' ? null : $value;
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

        return new HtmlString($this->markdown->toHtml($value));
    }

    public function toApi(mixed $value): mixed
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

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \Crom\GraphQL\Types\MarkdownType::make($types, 'Markdown');
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return $this->toApi($value);
    }
}
