<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasNestedFields;
use Illuminate\Support\Collection;

/**
 * Nested fields stored as a single associative array under the group handle.
 */
class Group extends Fieldtype
{
    use HasNestedFields;

    protected static string $handle = 'group';

    public static function description(): string
    {
        return 'A group of nested fields.';
    }

    public function configFields(): array
    {
        return [
            'fields' => [
                'type' => 'textarea',
                'display' => 'Nested fields (YAML)',
                'instructions' => "List of fields, e.g.\n- handle: title\n  field:\n    type: text",
            ],
        ];
    }

    /**
     * @return Collection<int, \Crom\Blueprints\Field>
     */
    public function fields(): Collection
    {
        return $this->nestedFields($this->config('fields', []));
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \Crom\GraphQL\NestedFieldTypes::object($types, $typeNamePrefix.'_Group', $this->fields());
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $value = is_array($value) ? $value : [];
        $resolved = [];
        foreach ($this->fields() as $field) {
            $handle = $field->handle();
            $resolved[$handle] = $field->fieldtype()->resolveGraphql(data_get($value, $handle));
            if (str_contains($handle, '.')) {
                $resolved[str_replace('.', '_', $handle)] = $resolved[$handle];
            }
        }

        return $resolved;
    }

    public function defaultValue(): mixed
    {
        $out = [];
        foreach ($this->fields() as $field) {
            data_set($out, $field->handle(), $field->defaultValue());
        }

        return $out;
    }

    public function rules(): array
    {
        return ['nullable', 'array'];
    }

    public function process(mixed $value): mixed
    {
        $processed = $this->processNested($this->fields(), $value);

        return $this->isEmptyGroup($processed) ? null : $processed;
    }

    public function preProcess(mixed $value): mixed
    {
        return $this->preProcessNested($this->fields(), is_array($value) ? $value : []);
    }

    public function augment(mixed $value): mixed
    {
        if (! is_array($value)) {
            return null;
        }

        return $this->augmentNested($this->fields(), $value);
    }

    private function isEmptyGroup(array $value): bool
    {
        foreach ($value as $item) {
            if ($item === null || $item === '' || $item === []) {
                continue;
            }
            if (is_array($item) && $this->isEmptyGroup($item)) {
                continue;
            }

            return false;
        }

        return true;
    }
}
