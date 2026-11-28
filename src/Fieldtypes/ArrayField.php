<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Key/value pairs (associative array).
 */
class ArrayField extends Fieldtype
{
    protected static string $handle = 'array';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return $types->json();
    }

    public static function title(): string
    {
        return 'Array';
    }

    public static function description(): string
    {
        return 'Key / value pairs.';
    }

    public function configFields(): array
    {
        return [
            'value_mode' => [
                'type' => 'select',
                'display' => 'Value mode',
                'choices' => [
                    'keyed' => 'Keys and values',
                    'single' => 'Keys only (values = keys)',
                ],
            ],
        ];
    }

    public function defaultValue(): mixed
    {
        return [];
    }

    public function rules(): array
    {
        return ['nullable', 'array'];
    }

    public function process(mixed $value): mixed
    {
        $out = [];

        foreach ((array) $value as $key => $item) {
            if (is_array($item) && array_key_exists('key', $item)) {
                $k = trim((string) ($item['key'] ?? ''));
                $v = $item['value'] ?? $k;
                if ($k === '') {
                    continue;
                }
                $out[$k] = is_scalar($v) || $v === null ? (string) ($v ?? '') : '';
            } elseif (is_string($key) && ! is_int($key)) {
                $out[$key] = is_scalar($item) || $item === null ? (string) ($item ?? '') : '';
            }
        }

        if ($this->config('value_mode') === 'single') {
            $out = array_combine(array_keys($out), array_keys($out)) ?: [];
        }

        return $out === [] ? null : $out;
    }

    public function preProcess(mixed $value): mixed
    {
        $rows = [];

        foreach ((array) $value as $key => $item) {
            if (is_array($item) && array_key_exists('key', $item)) {
                $rows[] = ['key' => (string) ($item['key'] ?? ''), 'value' => (string) ($item['value'] ?? '')];
            } else {
                $rows[] = ['key' => (string) $key, 'value' => is_scalar($item) || $item === null ? (string) ($item ?? '') : ''];
            }
        }

        return $rows;
    }

    public function augment(mixed $value): mixed
    {
        return is_array($value) ? $value : [];
    }

    public function preload(mixed $value): array
    {
        return ['rows' => $this->preProcess($value)];
    }
}
