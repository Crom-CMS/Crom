<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Hidden value on the form.
 */
class Hidden extends Fieldtype
{
    protected static string $handle = 'hidden';

    public static function description(): string
    {
        return 'A hidden value.';
    }

    public function process(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return $value ?? $this->defaultValue() ?? '';
    }
}
