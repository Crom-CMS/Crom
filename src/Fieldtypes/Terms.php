<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Content\Term;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Illuminate\Support\Str;

/**
 * Tags an entry with terms of a taxonomy. Stored as slug(s); typing a new term creates it on save.
 * Augmented to Term objects.
 */
class Terms extends Fieldtype
{
    protected static string $handle = 'terms';

    public function __construct(private readonly TermRepository $terms) {}

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $ref = $types->remember('TermRef', fn () => new \GraphQL\Type\Definition\ObjectType([
            'name' => 'TermRef',
            'fields' => [
                'slug' => \GraphQL\Type\Definition\Type::nonNull(\GraphQL\Type\Definition\Type::string()),
                'title' => \GraphQL\Type\Definition\Type::string(),
                'taxonomy' => \GraphQL\Type\Definition\Type::string(),
                'url' => \GraphQL\Type\Definition\Type::string(),
            ],
        ]));

        return $this->single() ? $ref : \GraphQL\Type\Definition\Type::listOf($ref);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $augmented = $this->augment($value);
        $map = function ($term) {
            if (! $term instanceof Term) {
                return null;
            }

            return [
                'slug' => $term->slug(),
                'title' => $term->title(),
                'taxonomy' => $term->taxonomyHandle(),
                'url' => $term->url(),
            ];
        };

        if ($augmented instanceof Term) {
            return $map($augmented);
        }

        return array_values(array_filter(array_map($map, (array) $augmented)));
    }

    public static function description(): string
    {
        return 'Tags or categories from a taxonomy. New terms can be created while typing.';
    }

    public function configFields(): array
    {
        return [
            'taxonomy' => [
                'type' => 'select',
                'display' => 'Taxonomy',
                'instructions' => 'Defaults to the taxonomy with the same handle as this field.',
                'choices' => app(TaxonomyRepository::class)->all()->mapWithKeys(fn ($taxonomy) => [$taxonomy->handle() => $taxonomy->title()])->all(),
            ],
            'max_items' => ['type' => 'integer', 'display' => 'Maximum terms', 'instructions' => '1 stores a single term instead of a list.'],
            'restrict' => ['type' => 'toggle', 'display' => 'Only existing terms', 'instructions' => 'Prevent editors from creating new terms here.'],
        ];
    }

    public function taxonomyHandle(): string
    {
        return (string) ($this->config('taxonomy') ?: $this->field?->handle() ?: '');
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

    public function canCreate(): bool
    {
        return ! $this->config('restrict', false);
    }

    public function rules(): array
    {
        return $this->maxItems() && ! $this->single() ? ['array', 'max:'.$this->maxItems()] : [];
    }

    /**
     * Turn CP input (existing slugs or new titles) into slugs, creating missing terms.
     */
    public function process(mixed $value): mixed
    {
        $taxonomy = $this->taxonomyHandle();
        $exists = $taxonomy !== '' && app(TaxonomyRepository::class)->find($taxonomy) !== null;
        $slugs = [];

        foreach ((array) $value as $item) {
            if (! is_scalar($item) || ($item = trim((string) $item)) === '') {
                continue;
            }

            if ($exists && $this->terms->find($taxonomy, $item)) {
                $slugs[] = $item;

                continue;
            }

            $slug = Str::slug($item);

            if ($slug === '') {
                continue;
            }

            if ($exists && ! $this->terms->find($taxonomy, $slug)) {
                if (! $this->canCreate()) {
                    continue;
                }

                Term::make($taxonomy, $slug, ['title' => $item])->save();
            }

            $slugs[] = $slug;
        }

        $slugs = array_values(array_unique($slugs));

        if ($this->maxItems()) {
            $slugs = array_slice($slugs, 0, $this->maxItems());
        }

        return $this->single() ? ($slugs[0] ?? null) : $slugs;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $value), fn ($v) => $v !== ''));
    }

    public function augment(mixed $value): mixed
    {
        $slugs = $this->preProcess($value);
        $found = $slugs === [] || $this->taxonomyHandle() === '' ? [] : $this->terms->findMany($this->taxonomyHandle(), $slugs)->all();

        return $this->single() ? ($found[0] ?? null) : $found;
    }

    public function preload(mixed $value): array
    {
        $options = $this->taxonomyHandle() === '' ? [] : $this->terms->all($this->taxonomyHandle())
            ->map(fn (Term $term) => ['value' => $term->slug(), 'label' => $term->title()])
            ->values()
            ->all();
        $labels = array_column($options, 'label', 'value');

        return [
            'selected' => array_map(fn (string $slug) => ['value' => $slug, 'label' => $labels[$slug] ?? $slug], $this->preProcess($value)),
            'options' => $options,
        ];
    }
}
