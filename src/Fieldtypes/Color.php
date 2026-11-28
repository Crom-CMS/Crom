<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Colour picker. Stores a CSS colour string (#rrggbb or named).
 */
class Color extends Fieldtype
{
    protected static string $handle = 'color';

    public static function description(): string
    {
        return 'Pick a colour.';
    }

    public function configFields(): array
    {
        return [
            'swatches' => ['type' => 'list', 'display' => 'Swatches', 'instructions' => 'Optional preset colours (comma-separated or list).'],
        ];
    }

    public function rules(): array
    {
        return ['nullable', 'string', 'max:40'];
    }

    public function process(mixed $value): mixed
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? $value : '';
    }
}
