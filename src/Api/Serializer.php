<?php

declare(strict_types=1);

namespace Crom\Api;

use Crom\Blueprints\Blueprint;
use Crom\Blueprints\Field;
use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Term;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\UserRepository;
use Crom\Fieldtypes\Assets as AssetsFieldtype;
use Crom\Fieldtypes\Date as DateFieldtype;
use Crom\Fieldtypes\Entries as EntriesFieldtype;
use Crom\Fieldtypes\Fieldtype;
use Crom\Fieldtypes\Markdown as MarkdownFieldtype;
use Crom\Fieldtypes\Users as UsersFieldtype;
use Crom\Resources\Resource;
use Crom\Resources\ResourceWriter;
use Crom\Sites\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;

/**
 * Serialize content for the REST API ({ data, meta, links }).
 */
final class Serializer
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly UserRepository $users,
    ) {}

    /**
     * @param  array<int, string>  $fields
     * @param  array<int, string>  $includes
     * @return array<string, mixed>
     */
    public function entry(Entry $entry, array $fields = [], array $includes = [], bool $expandRelations = false): array
    {
        $blueprint = $entry->blueprint();
        $data = [
            'id' => $entry->id(),
            'collection' => $entry->collectionHandle(),
            'blueprint' => $entry->blueprintHandle(),
            'slug' => $entry->slug(),
            'status' => $entry->status(),
            'published' => $entry->published(),
            'date' => $entry->date()?->toIso8601String(),
            'site' => $entry->site(),
            'uri' => $entry->uri(),
            'url' => $entry->url(),
            'parent' => $entry->parent(),
            'order' => $entry->order(),
            'origin' => $entry->originId(),
            'updated_at' => $entry->updatedAt()?->toIso8601String(),
        ];

        foreach ($blueprint->fields() as $field) {
            $handle = $field->handle();
            if (in_array($handle, ['slug', 'date'], true)) {
                continue;
            }
            $data[$handle] = $this->fieldValue($field, $entry->get($handle), $includes, $expandRelations || in_array($handle, $includes, true));
        }

        if ($fields !== []) {
            $keep = array_flip(array_merge(['id', 'url', 'api_url'], $fields));
            $data = array_intersect_key($data, $keep);
        }

        $data['api_url'] = JsonSafe::entryApiUrl($entry);

        return $data;
    }

    /**
     * @param  array<int, string>  $fields
     * @param  array<int, string>  $includes
     * @return array<string, mixed>
     */
    public function term(Term $term, array $fields = [], array $includes = []): array
    {
        $blueprint = $term->blueprint();
        $data = [
            'slug' => $term->slug(),
            'taxonomy' => $term->taxonomyHandle(),
            'site' => $term->site(),
            'title' => $term->title(),
            'uri' => $term->uri(),
            'url' => $term->url(),
            'origin' => $term->originId(),
            'api_url' => JsonSafe::termApiUrl($term),
        ];

        foreach ($blueprint->fields() as $field) {
            $handle = $field->handle();
            if (in_array($handle, ['title', 'slug'], true)) {
                continue;
            }
            $data[$handle] = $this->fieldValue($field, $term->get($handle), $includes, in_array($handle, $includes, true));
        }

        if ($fields !== []) {
            $keep = array_flip(array_merge(['slug', 'url', 'api_url', 'taxonomy'], $fields));
            $data = array_intersect_key($data, $keep);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function global(GlobalSet $global): array
    {
        $data = [
            'handle' => $global->handle(),
            'title' => $global->title(),
            'api_url' => url(trim((string) config('crom.api.route', 'api/crom'), '/').'/globals/'.$global->handle()),
        ];

        $fields = $global->blueprint()->fields();

        foreach ($fields as $field) {
            $data[$field->handle()] = $this->fieldValue($field, $global->get($field->handle()), [], false);
        }

        // Keep values that have no blueprint field (hand-set globals in tests / minimal blueprints).
        foreach ($global->data() as $key => $value) {
            if (! array_key_exists($key, $data)) {
                $data[$key] = JsonSafe::make($value);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function asset(Asset $asset): array
    {
        return JsonSafe::asset($asset);
    }

    /**
     * @param  array<int, string>  $fields
     * @param  array<int, string>  $includes
     * @return array<string, mixed>
     */
    public function resourceRecord(Resource $resource, Model $model, array $fields = [], array $includes = []): array
    {
        $raw = app(ResourceWriter::class)->extract($resource, $model);
        $data = [
            'id' => $model->getKey(),
            'resource' => $resource->handle(),
            'title' => $resource->titleOf($model),
            'url' => $resource->url($model),
            'api_url' => url(trim((string) config('crom.api.route', 'api/crom'), '/').'/resources/'.$resource->handle().'/'.$model->getKey()),
        ];

        $titleField = $resource->titleField();
        if (! array_key_exists($titleField, $data)) {
            $data[$titleField] = data_get($model, $titleField);
        }

        foreach ($resource->blueprint()->fields() as $field) {
            $handle = $field->handle();
            $data[$handle] = $this->fieldValue($field, data_get($raw, $handle), $includes, in_array($handle, $includes, true));
        }

        // Drop anything that slipped in that is not exposable (defence in depth).
        $data = array_filter(
            $data,
            fn ($key) => in_array($key, ['api_url'], true) || $resource->isExposable((string) $key),
            ARRAY_FILTER_USE_KEY,
        );

        if ($fields !== []) {
            $keep = array_flip(array_merge(['id', 'url', 'api_url', 'resource', 'title', $titleField], $fields));
            $data = array_intersect_key($data, $keep);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function site(Site $site): array
    {
        return $site->toArray();
    }

    /**
     * @param  mixed  $data
     * @return array{data: mixed, meta: array, links: array}
     */
    public function wrap(mixed $data, ?AbstractPaginator $paginator = null, array $extraMeta = []): array
    {
        $meta = $extraMeta;
        $links = [];

        if ($paginator) {
            $meta['pagination'] = [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ];
            $links = [
                'first' => $paginator->url(1),
                'last' => $paginator->url(max(1, $paginator->lastPage())),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];
            $data = $paginator->getCollection()->values()->all();
        }

        return ['data' => $data, 'meta' => (object) $meta, 'links' => (object) $links];
    }

    /**
     * @param  array<int, string>  $includes
     */
    private function fieldValue(Field $field, mixed $stored, array $includes, bool $expand): mixed
    {
        $fieldtype = $field->fieldtype();
        $custom = $fieldtype->toApi($stored);

        if (! $custom instanceof UseDefaultApiSerialization) {
            return $custom;
        }

        return $this->defaultToApi($fieldtype, $stored, $expand);
    }

    private function defaultToApi(Fieldtype $fieldtype, mixed $stored, bool $expand): mixed
    {
        if ($fieldtype instanceof MarkdownFieldtype) {
            if (! is_string($stored) || trim($stored) === '') {
                return null;
            }
            $html = $fieldtype->augment($stored);

            return [
                'html' => $html instanceof \Illuminate\Contracts\Support\Htmlable ? (string) $html->toHtml() : (string) $html,
                'raw' => $stored,
            ];
        }

        if ($fieldtype instanceof DateFieldtype) {
            $date = $fieldtype->augment($stored);

            return $date instanceof \DateTimeInterface ? $date->format(DATE_ATOM) : null;
        }

        if ($fieldtype instanceof AssetsFieldtype) {
            $augmented = $fieldtype->augment($stored);
            if ($augmented === null) {
                return null;
            }
            if ($augmented instanceof Asset) {
                return JsonSafe::asset($augmented);
            }
            if (is_array($augmented) || $augmented instanceof Collection) {
                return collect($augmented)->map(fn (Asset $a) => JsonSafe::asset($a))->values()->all();
            }
        }

        if ($fieldtype instanceof EntriesFieldtype) {
            $ids = $fieldtype->preProcess($stored);
            if ($expand) {
                $found = $ids === [] ? collect() : $this->entries->findMany($ids);
                $map = $found->keyBy(fn (Entry $e) => $e->id());
                $items = [];
                foreach ($ids as $id) {
                    $entry = $map->get($id);
                    if ($entry) {
                        $items[] = $this->entry($entry);
                    }
                }

                return $fieldtype->single() ? ($items[0] ?? null) : $items;
            }

            $refs = array_map(fn (string $id) => [
                'id' => $id,
                'api_url' => url(trim((string) config('crom.api.route', 'api/crom'), '/').'/collections/_/entries/'.$id),
            ], $ids);

            // Prefer real collection when we can resolve cheaply.
            if ($ids !== []) {
                $found = $this->entries->findMany($ids)->keyBy(fn (Entry $e) => $e->id());
                $refs = array_map(function (string $id) use ($found) {
                    $entry = $found->get($id);

                    return $entry
                        ? ['id' => $id, 'api_url' => JsonSafe::entryApiUrl($entry)]
                        : ['id' => $id, 'api_url' => null];
                }, $ids);
            }

            return $fieldtype->single() ? ($refs[0] ?? null) : $refs;
        }

        if ($fieldtype instanceof UsersFieldtype) {
            $ids = array_values(array_filter((array) $stored, fn ($v) => is_string($v) && $v !== ''));
            if ($expand) {
                $items = [];
                foreach ($ids as $id) {
                    $user = $this->users->find($id);
                    if ($user) {
                        $items[] = ['id' => $user->id(), 'name' => $user->name(), 'email' => $user->email()];
                    }
                }

                return $fieldtype->single() ? ($items[0] ?? null) : $items;
            }

            $refs = array_map(fn (string $id) => ['id' => $id], $ids);

            return $fieldtype->single() ? ($refs[0] ?? null) : $refs;
        }

        return JsonSafe::make($fieldtype->augment($stored));
    }

    /**
     * @return array{fields: array<int, string>, includes: array<int, string>, site: ?string, limit: int, page: int}
     */
    public static function queryOptions(Request $request): array
    {
        $fields = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('fields', '')))));
        $includes = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('include', '')))));
        $site = $request->query('site');
        $site = is_string($site) && $site !== '' ? $site : null;
        $limit = max(1, min(100, (int) $request->query('limit', 25)));
        $page = max(1, (int) $request->query('page', 1));

        return compact('fields', 'includes', 'site', 'limit', 'page');
    }
}
