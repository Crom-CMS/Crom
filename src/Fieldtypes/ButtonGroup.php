<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasOptions;

/**
 * Single choice shown as a row of buttons.
 */
class ButtonGroup extends Fieldtype
{
    use HasOptions;

    protected static string $handle = 'button_group';

    public static function title(): string
    {
        return 'Button group';
    }

    public static function description(): string
    {
        return 'Pick one option from a row of buttons.';
    }

    public function configFields(): array
    {
        return [
            'options' => ['type' => 'options', 'instructions' => 'The choices.'],
        ];
    }

    public function rules(): array
    {
        return $this->optionRules();
    }

    public function process(mixed $value): mixed
    {
        return $value === '' || $value === null ? null : (string) $value;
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
