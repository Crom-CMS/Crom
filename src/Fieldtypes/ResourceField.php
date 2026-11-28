<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Resources\AugmentedResource;
use Crom\Resources\ResourceManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Links to custom resource records. Stored as id(s), or synced through a
 * belongsTo / belongsToMany relation when "relation" is configured.
 */
class ResourceField extends Fieldtype
{
    protected static string $handle = 'resource';

    public function __construct(private readonly ResourceManager $resources) {}

    public static function title(): string
    {
        return 'Resource';
    }

    public static function description(): string
    {
        return 'Links to a custom Eloquent resource.';
    }

    public function configFields(): array
    {
        $choices = $this->resources->all()
            ->mapWithKeys(fn ($resource) => [$resource->handle() => $resource->title()])
            ->all();

        return [
            'resource' => [
                'type' => 'select',
                'display' => 'Resource',
                'instructions' => 'Which custom resource to pick from.',
                'choices' => $choices,
            ],
            'max_items' => [
                'type' => 'integer',
                'display' => 'Maximum items',
                'instructions' => '1 stores a single id instead of a list.',
            ],
            'relation' => [
                'type' => 'text',
                'display' => 'Eloquent relation',
                'instructions' => 'Optional belongsTo / belongsToMany method name on the parent model. When set, values sync through the relation instead of a column.',
            ],
        ];
    }

    public function resourceHandle(): ?string
    {
        $handle = $this->config('resource');

        return is_string($handle) && $handle !== '' ? $handle : null;
    }

    public function relationName(): ?string
    {
        $name = $this->config('relation');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function maxItems(): ?int
    {
        $max = $this->config('max_items');

        return $max === null ? null : max(1, (int) $max);
    }

    public function single(): bool
    {
        return $this->maxItems() === 1;
    }

    public function rules(): array
    {
        return $this->maxItems() && ! $this->single() ? ['array', 'max:'.$this->maxItems()] : [];
    }

    public function process(mixed $value): mixed
    {
        $ids = array_values(array_unique(array_filter(
            (array) $value,
            fn ($v) => $v !== null && $v !== '' && (is_string($v) || is_int($v)),
        )));

        $ids = array_map(function ($v) {
            if (is_string($v) && ctype_digit($v)) {
                return (int) $v;
            }

            return $v;
        }, $ids);

        if ($this->maxItems()) {
            $ids = array_slice($ids, 0, $this->maxItems());
        }

        return $this->single() ? ($ids[0] ?? null) : $ids;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== ''));
    }

    public function augment(mixed $value): mixed
    {
        $handle = $this->resourceHandle();
        if ($handle === null || ! $this->resources->has($handle)) {
            return $this->single() ? null : [];
        }

        $resource = $this->resources->get($handle);
        $ids = $this->preProcess($value);
        $found = [];

        foreach ($ids as $id) {
            $model = $resource->find($id);
            if ($model instanceof Model) {
                $found[] = new AugmentedResource($resource, $model);
            }
        }

        return $this->single() ? ($found[0] ?? null) : $found;
    }

    public function preload(mixed $value): array
    {
        $handle = $this->resourceHandle();
        $ids = $this->preProcess($value);
        $selected = [];

        if ($handle && $this->resources->has($handle)) {
            $resource = $this->resources->get($handle);
            foreach ($ids as $id) {
                $model = $resource->find($id);
                if ($model) {
                    $selected[] = [
                        'id' => $model->getKey(),
                        'title' => $resource->titleOf($model),
                    ];
                }
            }
        }

        return [
            'selected' => $selected,
            'resource' => $handle,
            'searchUrl' => $handle ? route('crom.resources.search', $handle) : null,
        ];
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $ref = $types->remember('ResourceRef', fn () => new \GraphQL\Type\Definition\ObjectType([
            'name' => 'ResourceRef',
            'fields' => [
                'id' => \GraphQL\Type\Definition\Type::nonNull(\GraphQL\Type\Definition\Type::id()),
                'title' => \GraphQL\Type\Definition\Type::string(),
                'url' => \GraphQL\Type\Definition\Type::string(),
            ],
        ]));

        return $this->single() ? $ref : \GraphQL\Type\Definition\Type::listOf($ref);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $augmented = $this->augment($value);
        $map = function ($item) {
            if (! $item instanceof AugmentedResource) {
                return null;
            }

            return [
                'id' => (string) $item->id(),
                'title' => $item->title(),
                'url' => $item->url(),
            ];
        };

        if ($augmented instanceof AugmentedResource) {
            return $map($augmented);
        }

        return array_values(array_filter(array_map($map, (array) $augmented)));
    }

    public function toApi(mixed $value): mixed
    {
        return $this->resolveGraphql($value);
    }
}
