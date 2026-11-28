<?php

declare(strict_types=1);

namespace Crom\Blueprints;

use Crom\Fieldtypes\FieldtypeRegistry;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Converts blueprint and fieldset YAML to the control panel editor's state and back.
 *
 * Editor state: { title, seo, tabs: [{ handle, title, items: [field | import] }] }
 *   field:  { kind: "field", handle, type, config: { display, instructions, width, required,
 *             rules, conditions: [{ field, value }], ...type options }, extra: { unknown keys } }
 *   import: { kind: "import", fieldset, prefix }
 *
 * Unknown keys (in the file or in a field's config) are kept untouched.
 */
class BlueprintSchema
{
    public const RESERVED_HANDLES = ['id', 'collection', 'status', 'uri', 'url', 'blueprint', 'updated_at', 'parent', 'order', 'site'];

    private const COMMON_KEYS = ['type', 'display', 'instructions', 'width', 'validate', 'if'];

    public function __construct(private readonly FieldtypeRegistry $fieldtypes) {}

    /**
     * @param  bool  $tabbed  blueprints have tabs, fieldsets a single list of fields
     */
    public function toEditor(array $contents, bool $tabbed = true, ?bool $seo = null): array
    {
        $tabs = [];

        if ($tabbed && isset($contents['tabs'])) {
            foreach ((array) $contents['tabs'] as $handle => $tab) {
                $tabs[] = [
                    'handle' => (string) $handle,
                    'title' => (string) ($tab['title'] ?? Str::headline((string) $handle)),
                    'items' => $this->itemsToEditor((array) ($tab['fields'] ?? [])),
                ];
            }
        } else {
            $tabs[] = [
                'handle' => $tabbed ? 'main' : 'fields',
                'title' => $tabbed ? __('Content') : '',
                'items' => $this->itemsToEditor((array) ($contents['fields'] ?? [])),
            ];
        }

        return [
            'title' => (string) ($contents['title'] ?? ''),
            'seo' => $seo === null ? null : ($contents['seo'] ?? true) !== false,
            'tabs' => $tabs,
        ];
    }

    /**
     * @param  array<int, string>  $fieldsets  available fieldset handles
     *
     * @throws ValidationException
     */
    public function fromEditor(array $state, array $original, bool $tabbed, array $fieldsets, ?string $self = null): array
    {
        $errors = [];
        $handles = [];
        $tabHandles = [];
        $tabs = [];

        $title = trim((string) ($state['title'] ?? ''));

        if ($title === '') {
            $errors['title'] = __('The title is required.');
        }

        foreach (array_values((array) ($state['tabs'] ?? [])) as $t => $tab) {
            $tabHandle = $tabbed ? trim((string) ($tab['handle'] ?? '')) : 'fields';

            if ($tabbed && ! preg_match('/^[a-z][a-z0-9_]*$/', $tabHandle)) {
                $errors["tabs.$t.handle"] = __('Tab handles use lowercase letters, numbers and underscores, starting with a letter.');
            } elseif (in_array($tabHandle, $tabHandles, true)) {
                $errors["tabs.$t.handle"] = __('Two tabs use the handle :handle.', ['handle' => $tabHandle]);
            }

            $tabHandles[] = $tabHandle;
            $items = [];

            foreach (array_values((array) ($tab['items'] ?? [])) as $i => $item) {
                $path = "tabs.$t.items.$i";

                if (($item['kind'] ?? 'field') === 'import') {
                    $fieldset = (string) ($item['fieldset'] ?? '');
                    $prefix = trim((string) ($item['prefix'] ?? ''));

                    if (! in_array($fieldset, $fieldsets, true) || $fieldset === $self) {
                        $errors["$path.fieldset"] = __('Choose an existing fieldset.');
                    }

                    if ($prefix !== '' && ! preg_match('/^[a-z0-9_]+$/', $prefix)) {
                        $errors["$path.prefix"] = __('Prefixes use lowercase letters, numbers and underscores.');
                    }

                    $items[] = array_filter(['import' => $fieldset, 'prefix' => $prefix], fn ($value) => $value !== '');

                    continue;
                }

                $handle = trim((string) ($item['handle'] ?? ''));

                if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/', $handle)) {
                    $errors["$path.handle"] = __('Field handles use lowercase letters, numbers and underscores, starting with a letter.');
                } elseif (in_array($handle, self::RESERVED_HANDLES, true)) {
                    $errors["$path.handle"] = __(':handle is reserved by Crom.', ['handle' => $handle]);
                } elseif (in_array($handle, $handles, true)) {
                    $errors["$path.handle"] = __('Two fields use the handle :handle.', ['handle' => $handle]);
                }

                $handles[] = $handle;
                $type = (string) ($item['type'] ?? '');

                if (! $this->fieldtypes->has($type)) {
                    $errors["$path.type"] = __('Unknown fieldtype :type.', ['type' => $type]);

                    continue;
                }

                $items[] = ['handle' => $handle, 'field' => $this->fieldFromEditor($type, (array) ($item['config'] ?? []), (array) ($item['extra'] ?? []))];
            }

            $tabs[$tabHandle] = ['title' => trim((string) ($tab['title'] ?? '')) ?: Str::headline($tabHandle), 'fields' => $items];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if (! $tabbed) {
            return ['title' => $title] + array_diff_key($original, array_flip(['title', 'fields', 'tabs'])) + [
                'fields' => $tabs['fields']['fields'] ?? [],
            ];
        }

        $contents = ['title' => $title] + array_diff_key($original, array_flip(['title', 'fields', 'tabs', 'seo']));

        if (array_key_exists('seo', $state) && $state['seo'] === false) {
            $contents['seo'] = false;
        }

        $contents['tabs'] = $tabs;

        return $contents;
    }

    /**
     * Fieldtypes for the editor's picker and settings panel.
     *
     * @return array<int, array{handle: string, title: string, description: string, options: array}>
     */
    public function fieldtypes(): array
    {
        $types = [];

        foreach (array_keys($this->fieldtypes->all()) as $handle) {
            $fieldtype = $this->fieldtypes->make($handle);

            $types[] = [
                'handle' => $handle,
                'title' => $fieldtype::title(),
                'description' => $fieldtype::description(),
                'options' => collect($fieldtype->configSchema())
                    ->map(fn (array $option, string $key) => ['key' => $key] + array_merge($option, [
                        'choices' => array_map(
                            fn ($value, $label) => ['value' => (string) $value, 'label' => (string) $label],
                            array_keys($option['choices']),
                            $option['choices'],
                        ),
                    ]))
                    ->values()
                    ->all(),
            ];
        }

        usort($types, fn ($a, $b) => strcmp($a['title'], $b['title']));

        return $types;
    }

    private function itemsToEditor(array $items): array
    {
        $result = [];

        foreach (array_values($items) as $item) {
            if (isset($item['import'])) {
                $result[] = ['kind' => 'import', 'fieldset' => (string) $item['import'], 'prefix' => (string) ($item['prefix'] ?? '')];

                continue;
            }

            if (! isset($item['handle'])) {
                continue;
            }

            $config = (array) ($item['field'] ?? []);
            $type = (string) ($config['type'] ?? 'text');
            $schema = $this->schemaFor($type);
            $rules = is_string($config['validate'] ?? null) ? explode('|', $config['validate']) : (array) ($config['validate'] ?? []);
            $rules = array_values(array_filter(array_map(fn ($rule) => is_string($rule) ? trim($rule) : $rule, $rules), fn ($rule) => $rule !== ''));

            $editor = [
                'display' => (string) ($config['display'] ?? ''),
                'instructions' => (string) ($config['instructions'] ?? ''),
                'width' => (int) ($config['width'] ?? 100),
                'required' => in_array('required', $rules, true),
                'rules' => implode('|', array_filter($rules, fn ($rule) => $rule !== 'required' && is_string($rule))),
                'conditions' => array_map(
                    fn ($field, $value) => ['field' => (string) $field, 'value' => $this->conditionToString($value)],
                    array_keys((array) ($config['if'] ?? [])),
                    (array) ($config['if'] ?? []),
                ),
            ];

            foreach ($schema as $key => $option) {
                $editor[$key] = $this->optionToEditor($option['type'], $config[$key] ?? null);
            }

            $result[] = [
                'kind' => 'field',
                'handle' => (string) $item['handle'],
                'type' => $type,
                'config' => $editor,
                'extra' => array_diff_key($config, array_flip([...self::COMMON_KEYS, ...array_keys($schema)])),
            ];
        }

        return $result;
    }

    private function fieldFromEditor(string $type, array $config, array $extra): array
    {
        $schema = $this->schemaFor($type);
        $field = ['type' => $type];

        foreach (['display', 'instructions'] as $key) {
            if (($value = trim((string) ($config[$key] ?? ''))) !== '') {
                $field[$key] = $value;
            }
        }

        $width = (int) ($config['width'] ?? 100);

        if ($width !== 100 && in_array($width, Field::WIDTHS, true)) {
            $field['width'] = $width;
        }

        $rules = array_values(array_unique(array_filter(array_map('trim', explode('|', (string) ($config['rules'] ?? ''))))));
        $rules = array_values(array_diff($rules, ['required']));

        if (! empty($config['required'])) {
            array_unshift($rules, 'required');
        }

        if ($rules) {
            $field['validate'] = $rules;
        }

        $conditions = [];

        foreach ((array) ($config['conditions'] ?? []) as $condition) {
            if (($name = trim((string) ($condition['field'] ?? ''))) !== '') {
                $conditions[$name] = $this->conditionFromString((string) ($condition['value'] ?? ''));
            }
        }

        if ($conditions) {
            $field['if'] = $conditions;
        }

        foreach ($schema as $key => $option) {
            $value = $this->optionFromEditor($option['type'], $config[$key] ?? null);

            if ($value !== null) {
                $field[$key] = $value;
            }
        }

        $known = [...self::COMMON_KEYS, ...array_keys($schema)];

        return $field + array_diff_key($extra, array_flip($known));
    }

    private function optionToEditor(string $type, mixed $value): mixed
    {
        return match ($type) {
            'toggle' => (bool) $value,
            'integer' => is_numeric($value) ? (int) $value : null,
            'list' => array_values(array_map('strval', array_filter((array) $value, 'is_scalar'))),
            'options' => $this->optionsToRows($value),
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    private function optionFromEditor(string $type, mixed $value): mixed
    {
        return match ($type) {
            'toggle' => $value ? true : null,
            'integer' => is_numeric($value) ? (int) $value : null,
            'list' => ($list = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) $value), fn ($v) => $v !== ''))) ? $list : null,
            'options' => $this->rowsToOptions((array) $value),
            default => ($string = trim((string) $value)) === '' ? null : $string,
        };
    }

    private function optionsToRows(mixed $options): array
    {
        $rows = [];

        foreach ((array) $options as $key => $label) {
            $rows[] = is_int($key) && array_is_list((array) $options)
                ? ['value' => (string) $label, 'label' => '']
                : ['value' => (string) $key, 'label' => (string) $label === (string) $key ? '' : (string) $label];
        }

        return $rows;
    }

    private function rowsToOptions(array $rows): ?array
    {
        $options = [];
        $labelled = false;

        foreach ($rows as $row) {
            $value = trim((string) ($row['value'] ?? ''));

            if ($value === '') {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));
            $labelled = $labelled || ($label !== '' && $label !== $value);
            $options[$value] = $label === '' ? $value : $label;
        }

        if (! $options) {
            return null;
        }

        return $labelled ? $options : array_keys($options);
    }

    private function conditionToString(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map(fn ($v) => $this->conditionToString($v), $value));
        }

        return match (true) {
            $value === true => 'true',
            $value === false => 'false',
            $value === null => 'null',
            default => (string) $value,
        };
    }

    private function conditionFromString(string $value): mixed
    {
        if (str_contains($value, ',')) {
            return array_map(fn ($part) => $this->conditionFromString(trim($part)), explode(',', $value));
        }

        return match (strtolower(trim($value))) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => is_numeric($value) ? $value + 0 : trim($value),
        };
    }

    /**
     * @return array<string, array>
     */
    private function schemaFor(string $type): array
    {
        return $this->fieldtypes->has($type) ? $this->fieldtypes->make($type)->configSchema() : [];
    }
}
