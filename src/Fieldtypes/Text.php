<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Single-line text input.
 */
class Text extends Fieldtype
{
    protected static string $handle = 'text';

    public const INPUT_TYPES = ['text', 'email', 'url', 'tel'];

    public static function description(): string
    {
        return 'A single line of text.';
    }

    public function configFields(): array
    {
        return [
            'input_type' => ['type' => 'select', 'display' => 'Input type', 'choices' => ['text' => 'Text', 'email' => 'Email', 'url' => 'URL', 'tel' => 'Phone']],
            'placeholder' => ['type' => 'text'],
            'character_limit' => ['type' => 'integer', 'instructions' => 'Maximum number of characters (enforced).'],
            'counter' => ['type' => 'integer', 'instructions' => 'Recommended length, shown as a counter (not enforced).'],
        ];
    }

    public function inputType(): string
    {
        $type = (string) $this->config('input_type', 'text');

        return in_array($type, self::INPUT_TYPES, true) ? $type : 'text';
    }

    public function rules(): array
    {
        $rules = ['string'];

        if ($limit = (int) $this->config('character_limit')) {
            $rules[] = 'max:'.$limit;
        }

        return match ($this->inputType()) {
            'email' => [...$rules, 'email'],
            'url' => [...$rules, 'url'],
            default => $rules,
        };
    }

    public function process(mixed $value): mixed
    {
        $value = is_scalar($value) ? trim((string) $value) : null;

        return $value === '' ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
