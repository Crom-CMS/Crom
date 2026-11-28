<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Fieldtypes\Concerns\HasNestedFields;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Blocks of different types (sets). Each row: `{ type: setHandle, ...fields }`.
 */
class Replicator extends Fieldtype
{
    use HasNestedFields;

    protected static string $handle = 'replicator';

    public static function description(): string
    {
        return 'Repeatable blocks of different types.';
    }

    public function configFields(): array
    {
        return [
            'sets' => [
                'type' => 'textarea',
                'display' => 'Sets (YAML)',
                'instructions' => "named_set:\n  display: Title\n  fields:\n    - handle: text\n      field:\n        type: textarea",
            ],
            'max_sets' => ['type' => 'integer', 'display' => 'Maximum blocks'],
            'collapse' => ['type' => 'toggle', 'display' => 'Collapse blocks by default'],
        ];
    }

    /**
     * @return array<string, array{display: string, fields: Collection}>
     */
    public function sets(): array
    {
        $raw = $this->config('sets', []);
        if (is_string($raw) && trim($raw) !== '') {
            try {
                $parsed = Yaml::parse($raw);
                $raw = is_array($parsed) ? $parsed : [];
            } catch (\Throwable) {
                $raw = [];
            }
        }

        $sets = [];
        foreach ((array) $raw as $handle => $set) {
            if (! is_array($set) || ! is_string($handle) || $handle === '') {
                continue;
            }
            $sets[$handle] = [
                'display' => (string) ($set['display'] ?? \Illuminate\Support\Str::headline($handle)),
                'fields' => $this->nestedFields($set['fields'] ?? []),
            ];
        }

        return $sets;
    }

    public function maxSets(): ?int
    {
        $max = $this->config('max_sets');

        return $max === null ? null : max(1, (int) $max);
    }

    public function emptyBlock(string $type): array
    {
        $sets = $this->sets();
        $block = ['type' => $type];

        foreach ($sets[$type]['fields'] ?? collect() as $field) {
            data_set($block, $field->handle(), $field->preProcess($field->defaultValue()));
        }

        return $block;
    }

    public function defaultValue(): mixed
    {
        return [];
    }

    public function rules(): array
    {
        $rules = ['nullable', 'array'];
        if ($this->maxSets() !== null) {
            $rules[] = 'max:'.$this->maxSets();
        }

        return $rules;
    }

    public function process(mixed $value): mixed
    {
        $sets = $this->sets();
        $blocks = [];

        foreach (array_values((array) $value) as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (! isset($sets[$type])) {
                continue;
            }
            $processed = $this->processNested($sets[$type]['fields'], $block);
            $processed['type'] = $type;
            $blocks[] = $processed;
        }

        if ($this->maxSets() !== null) {
            $blocks = array_slice($blocks, 0, $this->maxSets());
        }

        return $blocks === [] ? null : $blocks;
    }

    public function preProcess(mixed $value): mixed
    {
        $sets = $this->sets();
        $blocks = [];

        foreach (array_values((array) $value) as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (! isset($sets[$type])) {
                continue;
            }
            $pre = $this->preProcessNested($sets[$type]['fields'], $block);
            $pre['type'] = $type;
            $blocks[] = $pre;
        }

        return $blocks;
    }

    public function augment(mixed $value): mixed
    {
        $sets = $this->sets();

        return collect((array) $value)
            ->filter(fn ($block) => is_array($block) && isset($sets[(string) ($block['type'] ?? '')]))
            ->map(function (array $block) use ($sets) {
                $type = (string) $block['type'];
                $aug = $this->augmentNested($sets[$type]['fields'], $block);
                $aug['type'] = $type;

                return $aug;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{handle: string, display: string}>
     */
    public function setOptions(): array
    {
        return collect($this->sets())
            ->map(fn (array $set, string $handle) => ['handle' => $handle, 'display' => $set['display']])
            ->values()
            ->all();
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $setTypes = [];
        foreach ($this->sets() as $handle => $set) {
            $safe = \Crom\GraphQL\TypeManager::safeName($handle);
            $name = $typeNamePrefix.'_'.$safe;
            $setTypes[$safe] = \Crom\GraphQL\NestedFieldTypes::object(
                $types,
                $name,
                $set['fields'] ?? collect(),
                [
                    'type' => [
                        'type' => \GraphQL\Type\Definition\Type::nonNull(\GraphQL\Type\Definition\Type::string()),
                        'resolve' => fn (array $block) => (string) ($block['type'] ?? $handle),
                    ],
                ],
            );
        }

        if ($setTypes === []) {
            return \GraphQL\Type\Definition\Type::listOf($types->json());
        }

        $unionName = $typeNamePrefix.'_Sets';
        $union = $types->union($unionName, $setTypes, function ($value) use ($setTypes) {
            $type = is_array($value) ? (string) ($value['type'] ?? '') : '';
            $safe = \Crom\GraphQL\TypeManager::safeName($type);

            return $setTypes[$safe] ?? reset($setTypes) ?: null;
        });

        return \GraphQL\Type\Definition\Type::listOf($union);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $sets = $this->sets();
        $blocks = [];

        foreach (array_values((array) $value) as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (! isset($sets[$type])) {
                continue;
            }
            $resolved = ['type' => $type];
            foreach ($sets[$type]['fields'] as $field) {
                $handle = $field->handle();
                $resolved[$handle] = $field->fieldtype()->resolveGraphql(data_get($block, $handle));
                // Also expose underscored GraphQL field names for dotted handles.
                if (str_contains($handle, '.')) {
                    $resolved[str_replace('.', '_', $handle)] = $resolved[$handle];
                }
            }
            $blocks[] = $resolved;
        }

        return $blocks;
    }
}
