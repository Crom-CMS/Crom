<?php

declare(strict_types=1);

namespace Crom\Resources;

use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A configured Eloquent model exposed in the CP, templates, APIs and search.
 */
final class Resource
{
    /**
     * @param  array{
     *     model: class-string<Model>,
     *     title?: string,
     *     blueprint?: string,
     *     title_field?: string,
     *     listing?: array{columns?: list<string>, sort?: string},
     *     search?: list<string>,
     *     route?: string|null,
     *     template?: string|null,
     *     layout?: string|false|null,
     *     read_only?: bool,
     *     sitemap?: bool,
     * }  $config
     */
    public function __construct(
        private readonly string $handle,
        private readonly array $config,
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return (string) ($this->config['title'] ?? Str::headline($this->handle));
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        $class = (string) ($this->config['model'] ?? '');

        if ($class === '' || ! is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException("Resource [{$this->handle}] needs an Eloquent model class.");
        }

        return $class;
    }

    public function blueprintHandle(): string
    {
        return (string) ($this->config['blueprint'] ?? $this->handle);
    }

    public function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forResource($this);
    }

    public function titleField(): string
    {
        return (string) ($this->config['title_field'] ?? 'name');
    }

    /**
     * @return list<string>
     */
    public function listingColumns(): array
    {
        $columns = (array) data_get($this->config, 'listing.columns', [$this->titleField()]);

        return array_values(array_filter($columns, fn ($c) => is_string($c) && $c !== ''));
    }

    public function listingSort(): string
    {
        return (string) data_get($this->config, 'listing.sort', $this->titleField());
    }

    /**
     * @return list<string>
     */
    public function searchFields(): array
    {
        $fields = (array) ($this->config['search'] ?? [$this->titleField()]);

        return array_values(array_filter($fields, fn ($f) => is_string($f) && $f !== ''));
    }

    public function route(): ?string
    {
        $route = $this->config['route'] ?? null;

        return is_string($route) && $route !== '' ? $route : null;
    }

    public function template(): string
    {
        return (string) ($this->config['template'] ?? 'resources/'.$this->handle);
    }

    public function layout(): string|false
    {
        $layout = $this->config['layout'] ?? 'layout';

        return $layout === false ? false : (string) $layout;
    }

    public function readOnly(): bool
    {
        return (bool) ($this->config['read_only'] ?? false);
    }

    public function sitemap(): bool
    {
        return (bool) ($this->config['sitemap'] ?? false) && $this->route() !== null;
    }

    /**
     * Whether a model attribute/handle may be exposed publicly (API, templates, search).
     * Always allows id, title (alias), title_field, url, uri, and blueprint fields.
     */
    public function isExposable(string $handle): bool
    {
        if (in_array($handle, ['id', 'title', 'url', 'uri', 'resource'], true)) {
            return true;
        }

        if ($handle === $this->titleField()) {
            return true;
        }

        return $this->blueprint()->hasField($handle);
    }

    /**
     * Listing filters derived from blueprint fieldtypes.
     *
     * @return list<array{handle: string, display: string, type: string, options: array<string, string>}>
     */
    public function filterableFields(): array
    {
        $types = ['select', 'radio', 'button_group', 'toggle', 'date', 'resource'];
        $out = [];

        foreach ($this->blueprint()->fields() as $field) {
            $type = $field->type();
            if (! in_array($type, $types, true)) {
                continue;
            }

            $options = [];
            $fieldtype = $field->fieldtype();

            if ($type === 'toggle') {
                $options = ['1' => __('Yes'), '0' => __('No')];
            } elseif (method_exists($fieldtype, 'options')) {
                /** @var array<string, string> $options */
                $options = $fieldtype->options();
            } elseif ($type === 'resource' && $fieldtype instanceof \Crom\Fieldtypes\ResourceField) {
                $related = $fieldtype->resourceHandle();
                if ($related && app(ResourceManager::class)->has($related)) {
                    $target = app(ResourceManager::class)->get($related);
                    $options = $target->query()
                        ->orderBy($target->titleField())
                        ->limit(100)
                        ->get()
                        ->mapWithKeys(fn ($row) => [(string) $row->getKey() => $target->titleOf($row)])
                        ->all();
                }
            }

            $out[] = [
                'handle' => $field->handle(),
                'display' => $field->display(),
                'type' => $type,
                'options' => $options,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    public function newModel(): Model
    {
        $class = $this->modelClass();

        return new $class;
    }

    public function query(): Builder
    {
        return $this->modelClass()::query();
    }

    public function find(int|string $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function titleOf(Model $model): string
    {
        $value = data_get($model, $this->titleField());

        return $value === null || $value === '' ? '#'.$model->getKey() : (string) $value;
    }

    /**
     * Absolute or site-relative URL for a record when a route is configured.
     */
    public function url(Model $model): ?string
    {
        $pattern = $this->route();

        if ($pattern === null) {
            return null;
        }

        $path = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) use ($model) {
            $value = data_get($model, $m[1]);

            return $value === null ? '' : rawurlencode((string) $value);
        }, $pattern) ?? $pattern;

        $path = '/'.ltrim($path, '/');

        return url($path);
    }

    /**
     * Site-relative URI (no domain) for static cache / sitemap.
     */
    public function uri(Model $model): ?string
    {
        $pattern = $this->route();

        if ($pattern === null) {
            return null;
        }

        $path = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) use ($model) {
            $value = data_get($model, $m[1]);

            return $value === null ? '' : rawurlencode((string) $value);
        }, $pattern) ?? $pattern;

        return '/'.ltrim($path, '/');
    }
}
