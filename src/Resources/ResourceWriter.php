<?php

declare(strict_types=1);

namespace Crom\Resources;

use Crom\Events\ResourceDeleted;
use Crom\Events\ResourceSaved;
use Crom\Fieldtypes\ResourceField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;

/**
 * Writes blueprint-processed values onto an Eloquent model safely:
 * only blueprint field handles are assigned (mass-assignment protection).
 */
final class ResourceWriter
{
    /**
     * Apply processed blueprint values and persist. Relation-configured
     * resource fields are synced after save.
     *
     * @param  array<string, mixed>  $values  already blueprint-processed
     */
    public function save(Resource $resource, Model $model, array $values): Model
    {
        $blueprint = $resource->blueprint();
        $relations = [];

        foreach ($blueprint->fields() as $field) {
            $handle = $field->handle();
            $value = data_get($values, $handle);
            $fieldtype = $field->fieldtype();

            if ($fieldtype instanceof ResourceField && $fieldtype->relationName() !== null) {
                $relations[$handle] = [
                    'fieldtype' => $fieldtype,
                    'value' => $value,
                ];

                continue;
            }

            $this->setAttribute($model, $handle, $value);
        }

        $model->save();

        foreach ($relations as $item) {
            /** @var ResourceField $fieldtype */
            $fieldtype = $item['fieldtype'];
            $this->syncRelation($model, $fieldtype, $item['value']);
        }

        event(new ResourceSaved($resource->handle(), $model));

        return $model->refresh();
    }

    public function delete(Resource $resource, Model $model): void
    {
        $model->delete();
        event(new ResourceDeleted($resource->handle(), $model));
    }

    /**
     * Values currently on the model for blueprint fields (for preProcess).
     *
     * @return array<string, mixed>
     */
    public function extract(Resource $resource, Model $model): array
    {
        $data = [];

        foreach ($resource->blueprint()->fields() as $field) {
            $handle = $field->handle();
            $fieldtype = $field->fieldtype();

            if ($fieldtype instanceof ResourceField && $fieldtype->relationName() !== null) {
                $relation = $model->{$fieldtype->relationName()}();
                data_set($data, $handle, $this->relationIds($relation));

                continue;
            }

            data_set($data, $handle, data_get($model, $handle));
        }

        return $data;
    }

    private function setAttribute(Model $model, string $handle, mixed $value): void
    {
        if (! str_contains($handle, '.')) {
            $model->setAttribute($handle, $value);

            return;
        }

        [$root, $path] = explode('.', $handle, 2);
        $current = $model->getAttribute($root);

        if (! is_array($current)) {
            $current = is_object($current) ? (array) $current : [];
        }

        data_set($current, $path, $value);
        $model->setAttribute($root, $current);
    }

    private function syncRelation(Model $model, ResourceField $fieldtype, mixed $value): void
    {
        $name = $fieldtype->relationName();
        if ($name === null || ! method_exists($model, $name)) {
            return;
        }

        /** @var Relation $relation */
        $relation = $model->{$name}();
        $ids = array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== ''));

        if ($relation instanceof BelongsToMany) {
            $relation->sync($ids);

            return;
        }

        if ($relation instanceof BelongsTo) {
            $relation->associate($ids[0] ?? null);
            $model->save();
        }
    }

    /**
     * @return list<int|string>|int|string|null
     */
    private function relationIds(Relation $relation): mixed
    {
        if ($relation instanceof BelongsToMany) {
            return $relation->pluck($relation->getRelated()->getQualifiedKeyName())->all();
        }

        if ($relation instanceof BelongsTo) {
            return $relation->getParent()->getAttribute($relation->getForeignKeyName());
        }

        $related = $relation->getResults();

        if ($related instanceof Model) {
            return $related->getKey();
        }

        if ($related instanceof \Illuminate\Support\Collection) {
            return $related->map(fn (Model $m) => $m->getKey())->all();
        }

        return null;
    }

    /**
     * Flatten nested processed values to only keys that exist on the blueprint
     * (top-level roots for dotted handles). Used by make-resource / tests.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function onlyBlueprintKeys(Resource $resource, array $values): array
    {
        $allowed = [];

        foreach ($resource->blueprint()->fields() as $field) {
            $handle = $field->handle();
            if (Arr::has($values, $handle) || data_get($values, $handle) !== null) {
                data_set($allowed, $handle, data_get($values, $handle));
            } elseif (array_key_exists(explode('.', $handle)[0], $values) && str_contains($handle, '.')) {
                data_set($allowed, $handle, data_get($values, $handle));
            }
        }

        return $allowed;
    }
}
