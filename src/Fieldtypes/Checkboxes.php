<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasOptions;

/**
 * Checkboxes (multiple choice).
 */
class Checkboxes extends Fieldtype
{
    use HasOptions;

    protected static string $handle = 'checkboxes';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::listOf(\GraphQL\Type\Definition\Type::string());
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return array_values(array_map('strval', (array) $value));
    }

    public static function description(): string
    {
        return 'Pick several values from a list of checkboxes.';
    }

    public function configFields(): array
    {
        return [
            'options' => ['type' => 'options', 'instructions' => 'The choices. Leave the label empty to use the value.'],
            'inline' => ['type' => 'toggle', 'display' => 'Show on one line'],
        ];
    }

    public function defaultValue(): mixed
    {
        return [];
    }

    public function rules(): array
    {
        return ['array'];
    }

    public function process(mixed $value): mixed
    {
        $allowed = array_keys($this->options());

        return array_values(array_filter((array) $value, fn ($v) => in_array((string) $v, $allowed, true)));
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_map('strval', (array) $value));
    }

    public function augment(mixed $value): mixed
    {
        return $this->optionList($value);
    }
}
