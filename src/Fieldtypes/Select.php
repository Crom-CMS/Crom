<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasOptions;

/**
 * Dropdown with one or (with "multiple") several values.
 */
class Select extends Fieldtype
{
    use HasOptions;

    protected static string $handle = 'select';

    public static function description(): string
    {
        return 'Pick one or several values from a dropdown.';
    }

    public function configFields(): array
    {
        return [
            'options' => ['type' => 'options', 'instructions' => 'The choices. Leave the label empty to use the value.'],
            'multiple' => ['type' => 'toggle', 'display' => 'Allow several values'],
            'placeholder' => ['type' => 'text', 'instructions' => 'Label of the empty choice.'],
        ];
    }

    public function multiple(): bool
    {
        return (bool) $this->config('multiple', false);
    }

    public function defaultValue(): mixed
    {
        return $this->multiple() ? [] : null;
    }

    public function rules(): array
    {
        return $this->multiple() ? ['array'] : $this->optionRules();
    }

    public function process(mixed $value): mixed
    {
        if ($this->multiple()) {
            return array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== ''));
        }

        return $value === '' || is_array($value) ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        if ($this->multiple()) {
            return array_values((array) $value);
        }

        return $value === null ? '' : (string) $value;
    }

    public function augment(mixed $value): mixed
    {
        return $this->multiple() ? $this->optionList($value) : $this->option($value);
    }
}
