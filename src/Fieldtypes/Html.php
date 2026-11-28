<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Illuminate\Support\HtmlString;

/**
 * Raw HTML for templates. Escaped lightly: only strips script/iframe by default.
 */
class Html extends Fieldtype
{
    protected static string $handle = 'html';

    public static function description(): string
    {
        return 'Raw HTML output in templates.';
    }

    public function configFields(): array
    {
        return [
            'rows' => ['type' => 'integer', 'display' => 'Rows'],
        ];
    }

    public function rules(): array
    {
        return ['nullable', 'string'];
    }

    public function process(mixed $value): mixed
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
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

        $clean = preg_replace('#<(script|iframe|object|embed)[^>]*>.*?</\1>#is', '', $value) ?? $value;
        $clean = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;

        return new HtmlString($clean);
    }
}
