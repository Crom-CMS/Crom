<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Api\QueryFilters;
use Crom\Api\Serializer;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Revisions\RevisionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EntriesController
{
    use RespondsWithApi;

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly BlueprintRepository $blueprints,
        private readonly RevisionManager $revisions,
    ) {}

    public function index(Request $request, string $collection): JsonResponse
    {
        return $this->cached($request, 'entries', function () use ($request, $collection) {
            $this->collections->find($collection) ?? abort(404);
            $opts = Serializer::queryOptions($request);
            $query = $this->entries->query()->whereCollection($collection);

            if ($opts['site'] === '*') {
                $query->whereSite('*');
            } elseif ($opts['site']) {
                $query->whereSite($opts['site']);
            }

            if (! $this->gate()->isAuthenticated($request) || ! $request->boolean('drafts')) {
                $query->where('status', Entry::PUBLISHED);
            }

            QueryFilters::apply($query, $request);
            $paginator = $query->paginate($opts['limit'], $opts['page']);
            $paginator->setCollection(
                $paginator->getCollection()->map(
                    fn (Entry $entry) => $this->serializer()->entry($entry, $opts['fields'], $opts['includes'])
                )
            );

            return $this->json($this->serializer()->wrap(null, $paginator));
        });
    }

    public function show(Request $request, string $collection, string $id): JsonResponse
    {
        return $this->cached($request, 'entries', function () use ($request, $collection, $id) {
            $entry = $this->findEntry($collection, $id);
            if (! $this->gate()->isAuthenticated($request) && ! $entry->published()) {
                abort(404);
            }
            $opts = Serializer::queryOptions($request);

            return $this->json($this->serializer()->wrap(
                $this->serializer()->entry($entry, $opts['fields'], $opts['includes'])
            ));
        });
    }

    public function store(Request $request, string $collection): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'entries')) {
            return $denied;
        }

        $model = $this->collections->find($collection) ?? abort(404);
        $payload = $this->validatedPayload($request, $collection);
        $entry = Entry::make($collection)
            ->setData($payload['data'])
            ->setSlug($payload['slug'])
            ->setStatus($payload['status'])
            ->setSite($payload['site']);

        if ($payload['date'] !== null) {
            $entry->setDate($payload['date']);
        }
        if ($payload['blueprint'] !== null) {
            $entry->setBlueprint($payload['blueprint']);
        }

        $this->entries->save($entry);
        $this->recordRevision($request, $entry, 'save');
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap($this->serializer()->entry($entry)), 201);
    }

    public function update(Request $request, string $collection, string $id): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'entries')) {
            return $denied;
        }

        $entry = $this->findEntry($collection, $id);
        $payload = $this->validatedPayload($request, $collection, $entry);

        $entry->setData(array_replace($entry->data(), $payload['data']));
        if (array_key_exists('slug', $request->all()) || isset($payload['slug'])) {
            $entry->setSlug($payload['slug']);
        }
        if ($request->has('status')) {
            $entry->setStatus($payload['status']);
        }
        if ($payload['date'] !== null || $request->has('date')) {
            $entry->setDate($payload['date']);
        }
        if ($payload['site'] && $request->has('site')) {
            $entry->setSite($payload['site']);
        }

        $this->entries->save($entry);
        $this->recordRevision($request, $entry, 'save');
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap($this->serializer()->entry($entry)));
    }

    public function destroy(Request $request, string $collection, string $id): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'entries')) {
            return $denied;
        }

        $entry = $this->findEntry($collection, $id);
        $this->entries->delete($entry);
        $this->cache()->bump();

        return $this->json(['data' => null, 'meta' => (object) [], 'links' => (object) []], 200);
    }

    private function findEntry(string $collection, string $id): Entry
    {
        $entry = $this->entries->find($id);
        abort_unless($entry && $entry->collectionHandle() === $collection, 404);

        return $entry;
    }

    /**
     * @return array{data: array, slug: string, status: string, site: string, date: ?\Illuminate\Support\Carbon, blueprint: ?string}
     */
    private function validatedPayload(Request $request, string $collection, ?Entry $existing = null): array
    {
        $model = $this->collections->find($collection) ?? abort(404);
        $blueprintHandle = $request->input('blueprint') ?? $existing?->blueprintHandle();
        $blueprint = $this->blueprints->forCollection($model, is_string($blueprintHandle) ? $blueprintHandle : null);

        $flat = $request->has('data')
            ? (array) $request->input('data', [])
            : collect($request->all())->except(['status', 'site', 'blueprint', 'id', 'collection'])->all();

        // Top-level date/slug also apply when the client uses a data bag.
        if ($request->has('data')) {
            if ($request->filled('slug')) {
                $flat['slug'] = $request->input('slug');
            }
            if ($request->exists('date')) {
                $flat['date'] = $request->input('date');
            }
        }

        // PATCH: fill required system fields from the existing entry when omitted.
        if ($existing) {
            $flat['slug'] ??= $existing->slug();
            if ($model->dated() && ! array_key_exists('date', $flat)) {
                $flat['date'] = $existing->date()?->format('Y-m-d H:i:s') ?? $existing->date()?->toDateString();
            }
            foreach ($existing->data() as $key => $value) {
                if (! array_key_exists($key, $flat)) {
                    $flat[$key] = $value;
                }
            }
        }

        $rules = $blueprint->rules($flat, '');
        $validator = Validator::make($flat, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $blueprint->process($flat);
        $slug = (string) ($request->input('slug') ?? $data['slug'] ?? $existing?->slug() ?? '');
        unset($data['slug']);

        $date = null;
        if ($model->dated()) {
            $rawDate = $data['date'] ?? $request->input('date') ?? $existing?->date();
            unset($data['date']);
            if ($rawDate) {
                $date = $rawDate instanceof \DateTimeInterface
                    ? \Illuminate\Support\Carbon::instance(\DateTimeImmutable::createFromInterface($rawDate))
                    : \Illuminate\Support\Carbon::parse((string) $rawDate);
            }
        }

        $status = (string) ($request->input('status') ?? $existing?->status() ?? Entry::DRAFT);
        $site = (string) ($request->input('site') ?? $existing?->site() ?? app(\Crom\Sites\Sites::class)->current()->handle());

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'The slug field is required.']);
        }

        return [
            'data' => $data,
            'slug' => $slug,
            'status' => $status,
            'site' => $site,
            'date' => $date,
            'blueprint' => is_string($blueprintHandle) ? $blueprintHandle : null,
        ];
    }

    private function recordRevision(Request $request, Entry $entry, string $action): void
    {
        if (! config('crom.revisions.enabled', true)) {
            return;
        }
        $collection = $this->collections->find($entry->collectionHandle());
        if ($collection && ! $collection->revisionsEnabled()) {
            return;
        }

        $this->revisions->record($entry, $action, null, $this->gate()->user($request));
    }
}
