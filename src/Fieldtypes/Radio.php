<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasOptions;

/**
 * Radio buttons (single choice).
 */
class Radio extends Fieldtype
{
    use HasOptions;

    protected static string $handle = 'radio';

    public static function description(): string
    {
        return 'Pick one value from a list of buttons.';
    }

    public function configFields(): array
    {
        return [
            'options' => ['type' => 'options', 'instructions' => 'The choices. Leave the label empty to use the value.'],
            'inline' => ['type' => 'toggle', 'display' => 'Show on one line'],
        ];
    }

    public function rules(): array
    {
        return $this->optionRules();
    }

    public function preProcess(mixed $value): mixed
    {
        return $value === null ? '' : (string) $value;
    }

    public function augment(mixed $value): mixed
    {
        return $this->option($value);
    }
}
