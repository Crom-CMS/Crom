<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Time of day (H:i).
 */
class Time extends Fieldtype
{
    protected static string $handle = 'time';

    public static function description(): string
    {
        return 'A time of day.';
    }

    public function rules(): array
    {
        return ['nullable', 'date_format:H:i'];
    }

    public function process(mixed $value): mixed
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : null;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? substr($value, 0, 5) : '';
    }
}
