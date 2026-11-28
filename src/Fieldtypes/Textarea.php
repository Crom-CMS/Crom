<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Multi-line plain text.
 */
class Textarea extends Text
{
    protected static string $handle = 'textarea';

    public static function description(): string
    {
        return 'Several lines of plain text.';
    }

    public function configFields(): array
    {
        return [
            'placeholder' => ['type' => 'text'],
            'rows' => ['type' => 'integer', 'instructions' => 'Visible rows (default 4).'],
            'character_limit' => ['type' => 'integer', 'instructions' => 'Maximum number of characters (enforced).'],
            'counter' => ['type' => 'integer', 'instructions' => 'Recommended length, shown as a counter (not enforced).'],
        ];
    }

    public function inputType(): string
    {
        return 'text';
    }

    public function process(mixed $value): mixed
    {
        $value = is_scalar($value) ? rtrim(str_replace("\r\n", "\n", (string) $value)) : null;

        return $value === '' ? null : $value;
    }
}
