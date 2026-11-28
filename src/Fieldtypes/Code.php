<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Monospace code / HTML / JSON editor.
 */
class Code extends Fieldtype
{
    protected static string $handle = 'code';

    public static function description(): string
    {
        return 'Monospace code or markup.';
    }

    public function configFields(): array
    {
        return [
            'mode' => ['type' => 'text', 'display' => 'Language hint', 'instructions' => 'Shown as a label (html, css, js, yaml…).'],
            'rows' => ['type' => 'integer', 'display' => 'Rows'],
        ];
    }

    public function rules(): array
    {
        return ['nullable', 'string'];
    }

    public function process(mixed $value): mixed
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? $value : '';
    }
}
