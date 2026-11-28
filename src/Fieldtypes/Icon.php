<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Icon name from a fixed list (or free text).
 */
class Icon extends Fieldtype
{
    protected static string $handle = 'icon';

    public static function description(): string
    {
        return 'An icon name.';
    }

    public function configFields(): array
    {
        return [
            'options' => ['type' => 'list', 'display' => 'Allowed icons', 'instructions' => 'Leave empty to allow any short name.'],
        ];
    }

    public function rules(): array
    {
        return ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'];
    }

    public function process(mixed $value): mixed
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') return null;
        $options = array_filter(array_map('strval', (array) $this->config('options', [])));
        if ($options && ! in_array($value, $options, true)) return null;
        return $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? $value : '';
    }
}
