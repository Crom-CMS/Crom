<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;

/**
 * Links to other entries. Stored as id(s); augmented to published Entry objects,
 * loaded in one batch per field.
 */
class Entries extends Fieldtype
{
    protected static string $handle = 'entries';

    public function __construct(private readonly EntryRepository $entries) {}

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        // Prefer EntryInterface when the schema has registered it (full typed entries).
        $entry = $types->get('EntryInterface');
        if ($entry === null) {
            $entry = $types->remember('EntryRef', fn () => new \GraphQL\Type\Definition\ObjectType([
                'name' => 'EntryRef',
                'fields' => [
                    'id' => \GraphQL\Type\Definition\Type::nonNull(\GraphQL\Type\Definition\Type::string()),
                    'title' => \GraphQL\Type\Definition\Type::string(),
                    'url' => \GraphQL\Type\Definition\Type::string(),
                ],
            ]));
        }

        return $this->single() ? $entry : \GraphQL\Type\Definition\Type::listOf($entry);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $augmented = $this->augment($value);

        if ($augmented instanceof Entry) {
            return $augmented;
        }

        return array_values(array_filter((array) $augmented, fn ($e) => $e instanceof Entry));
    }

    public static function description(): string
    {
        return 'Links to other entries.';
    }

    public function configFields(): array
    {
        return [
            'collections' => [
                'type' => 'list',
                'display' => 'Collections',
                'instructions' => 'Leave empty to allow every collection.',
                'choices' => app(CollectionRepository::class)->all()->mapWithKeys(fn ($collection) => [$collection->handle() => $collection->title()])->all(),
            ],
            'max_items' => ['type' => 'integer', 'display' => 'Maximum entries', 'instructions' => '1 stores a single entry instead of a list.'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function collections(): array
    {
        return array_values((array) $this->config('collections', []));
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
        $ids = array_values(array_unique(array_filter((array) $value, fn ($v) => is_string($v) && $v !== '')));

        if ($this->maxItems()) {
            $ids = array_slice($ids, 0, $this->maxItems());
        }

        return $this->single() ? ($ids[0] ?? null) : $ids;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));
    }

    public function augment(mixed $value): mixed
    {
        $ids = $this->preProcess($value);
        $found = $ids === [] ? [] : $this->entries->findMany($ids)->filter(fn (Entry $e) => $e->published())->values()->all();

        return $this->single() ? ($found[0] ?? null) : $found;
    }

    public function preload(mixed $value): array
    {
        $ids = $this->preProcess($value);

        return $ids === [] ? [] : $this->entries->findMany($ids)
            ->map(fn (Entry $entry) => [
                'id' => $entry->id(),
                'title' => $entry->title(),
                'collection' => $entry->collectionHandle(),
                'status' => $entry->status(),
            ])
            ->values()
            ->all();
    }
}
