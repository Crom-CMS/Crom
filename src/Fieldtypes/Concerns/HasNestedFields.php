<?php

declare(strict_types=1);

namespace Crom\Fieldtypes\Concerns;

use Crom\Blueprints\Field;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Builds Field objects from nested blueprint config (`fields` / `sets`).
 */
trait HasNestedFields
{
    /**
     * @return Collection<int, Field>
     */
    protected function nestedFields(mixed $items): Collection
    {
        $items = $this->normalizeItems($items);
        $fields = new Collection;

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['handle'])) {
                continue;
            }

            $fields->push(new Field((string) $item['handle'], (array) ($item['field'] ?? [])));
        }

        return $fields->values();
    }

    /**
     * @return array<int, array>
     */
    protected function normalizeItems(mixed $items): array
    {
        if (is_string($items) && trim($items) !== '') {
            try {
                $parsed = Yaml::parse($items);
                $items = is_array($parsed) ? ($parsed['fields'] ?? $parsed) : [];
            } catch (\Throwable) {
                return [];
            }
        }

        return array_values(array_filter((array) $items, 'is_array'));
    }

    /**
     * @param  Collection<int, Field>  $fields
     */
    protected function processNested(Collection $fields, mixed $values): array
    {
        $values = is_array($values) ? $values : [];

        foreach ($fields as $field) {
            data_set($values, $field->handle(), $field->process(data_get($values, $field->handle())));
        }

        return $values;
    }

    /**
     * @param  Collection<int, Field>  $fields
     */
    protected function preProcessNested(Collection $fields, mixed $values): array
    {
        $values = is_array($values) ? $values : [];
        $out = [];

        foreach ($fields as $field) {
            data_set($out, $field->handle(), $field->preProcess(data_get($values, $field->handle())));
        }

        return $out;
    }

    /**
     * @param  Collection<int, Field>  $fields
     */
    protected function augmentNested(Collection $fields, mixed $values): array
    {
        $values = is_array($values) ? $values : [];
        $out = [];

        foreach ($fields as $field) {
            data_set($out, $field->handle(), $field->augment(data_get($values, $field->handle())));
        }

        return $out + array_diff_key($values, $out);
    }
}
