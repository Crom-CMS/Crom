<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Api\ApiGate;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\FormRepository;
use Crom\Events\FormSubmitted;
use Crom\Forms\Form;
use Crom\Forms\FormProtector;
use Crom\Forms\FormUploader;
use Crom\Forms\Submission;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use Crom\Revisions\RevisionManager;
use Crom\Sites\Sites;
use GraphQL\Error\UserError;
use GraphQL\Type\Definition\Type;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Opt-in GraphQL mutations (crom.graphql.write).
 */
final class MutationRoot
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly BlueprintRepository $blueprints,
        private readonly FormRepository $forms,
        private readonly RevisionManager $revisions,
        private readonly FormProtector $protector,
        private readonly FormUploader $uploader,
        private readonly Sites $sites,
        private readonly ApiGate $gate,
        private readonly ?ResourceManager $resources = null,
        private readonly ?ResourceWriter $resourceWriter = null,
    ) {}

    private function resources(): ResourceManager
    {
        return $this->resources ?? app(ResourceManager::class);
    }

    private function resourceWriter(): ResourceWriter
    {
        return $this->resourceWriter ?? app(ResourceWriter::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function fields(SchemaBuilder $schema): array
    {
        $json = $schema->typeManager()->json();

        return [
            'createEntry' => [
                'type' => $schema->entryInterface(),
                'args' => [
                    'collection' => Type::nonNull(Type::string()),
                    'data' => Type::nonNull($json),
                    'status' => Type::string(),
                    'site' => Type::string(),
                    'blueprint' => Type::string(),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->createEntry($args, $ctx),
            ],
            'updateEntry' => [
                'type' => $schema->entryInterface(),
                'args' => [
                    'collection' => Type::nonNull(Type::string()),
                    'id' => Type::nonNull(Type::id()),
                    'data' => Type::nonNull($json),
                    'status' => Type::string(),
                    'site' => Type::string(),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->updateEntry($args, $ctx),
            ],
            'deleteEntry' => [
                'type' => Type::boolean(),
                'args' => [
                    'collection' => Type::nonNull(Type::string()),
                    'id' => Type::nonNull(Type::id()),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->deleteEntry($args, $ctx),
            ],
            'submitForm' => [
                'type' => $json,
                'args' => [
                    'handle' => Type::nonNull(Type::string()),
                    'data' => Type::nonNull($json),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->submitForm($args, $ctx),
            ],
            'createResource' => [
                'type' => $schema->resourceInterface(),
                'args' => [
                    'resource' => Type::nonNull(Type::string()),
                    'data' => Type::nonNull($json),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->createResource($args, $ctx, $schema),
            ],
            'updateResource' => [
                'type' => $schema->resourceInterface(),
                'args' => [
                    'resource' => Type::nonNull(Type::string()),
                    'id' => Type::nonNull(Type::id()),
                    'data' => Type::nonNull($json),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->updateResource($args, $ctx, $schema),
            ],
            'deleteResource' => [
                'type' => Type::boolean(),
                'args' => [
                    'resource' => Type::nonNull(Type::string()),
                    'id' => Type::nonNull(Type::id()),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->deleteResource($args, $ctx),
            ],
        ];
    }

    private function authorizeWrite(Request $request, string $resource): void
    {
        if (! config('crom.graphql.write')) {
            throw new UserError('GraphQL mutations are disabled.');
        }

        // Reuse resource enable map + token abilities; GraphQL write is gated by
        // crom.graphql.write (not crom.api.write) so REST and GraphQL can differ.
        if (! $this->gate->resourceEnabled($resource)) {
            throw new UserError('Resource not available.');
        }

        $token = \Crom\Api\Middleware\AuthenticateApiToken::token($request);
        if (! $token) {
            throw new UserError('API token required.');
        }
        if (! $token->can('write', $resource)) {
            throw new UserError('Token lacks write ability for this resource.');
        }
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function createEntry(array $args, Request $request): Entry
    {
        $this->authorizeWrite($request, 'entries');
        $collection = $args['collection'];
        $model = $this->collections->find($collection) ?? throw new UserError('Collection not found.');
        $payload = $this->validatedPayload($args, $collection);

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
        $this->recordRevision($request, $entry);

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function updateEntry(array $args, Request $request): Entry
    {
        $this->authorizeWrite($request, 'entries');
        $entry = $this->entries->find((string) $args['id']);
        if (! $entry || $entry->collectionHandle() !== $args['collection']) {
            throw new UserError('Entry not found.');
        }

        $payload = $this->validatedPayload($args, $args['collection'], $entry);
        $entry->setData(array_replace($entry->data(), $payload['data']));
        $entry->setSlug($payload['slug']);
        if (isset($args['status'])) {
            $entry->setStatus($payload['status']);
        }
        if ($payload['date'] !== null) {
            $entry->setDate($payload['date']);
        }
        if (isset($args['site']) && $payload['site']) {
            $entry->setSite($payload['site']);
        }

        $this->entries->save($entry);
        $this->recordRevision($request, $entry);

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function deleteEntry(array $args, Request $request): bool
    {
        $this->authorizeWrite($request, 'entries');
        $entry = $this->entries->find((string) $args['id']);
        if (! $entry || $entry->collectionHandle() !== $args['collection']) {
            throw new UserError('Entry not found.');
        }
        $this->entries->delete($entry);

        return true;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function submitForm(array $args, Request $request): array
    {
        $this->authorizeWrite($request, 'forms');
        $form = $this->forms->find($args['handle']) ?? throw new UserError('Form not found.');
        $input = is_array($args['data'] ?? null) ? $args['data'] : [];

        if (! empty($input[$form->honeypot()] ?? null)) {
            return ['ok' => true];
        }

        // Timing spam: GraphQL has no signed start token; skip unless present on request.
        if ($this->protector->startedTooFastOrExpired($request)) {
            return ['ok' => true];
        }

        $values = [];
        $rules = [];
        foreach ($form->fields() as $field) {
            if (! in_array($field->type(), Form::FIELDTYPES, true)) {
                continue;
            }
            $values[$field->handle()] = $input[$field->handle()] ?? null;
            $rules[$field->handle()] = $field->rules();
        }

        $validator = Validator::make($values, $rules);
        if ($validator->fails()) {
            throw new UserError(json_encode(['validation' => $validator->errors()->toArray()]) ?: 'Validation failed.');
        }

        $data = [];
        foreach ($form->fields() as $field) {
            if (! in_array($field->type(), Form::FIELDTYPES, true)) {
                continue;
            }
            $raw = $values[$field->handle()] ?? null;
            $data[$field->handle()] = $field->type() === 'files'
                ? $this->uploader->store($form, $field, $raw)
                : $field->process($raw);
        }

        $submission = Submission::make($form->handle(), $data);
        if ($form->storesSubmissions()) {
            $submission->save();
        }
        event(new FormSubmitted($form, $submission));

        return [
            'ok' => true,
            'id' => $submission->id(),
            'message' => $form->successMessage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{data: array, slug: string, status: string, site: string, date: ?\Illuminate\Support\Carbon, blueprint: ?string}
     */
    private function validatedPayload(array $args, string $collection, ?Entry $existing = null): array
    {
        $model = $this->collections->find($collection) ?? throw new UserError('Collection not found.');
        $blueprintHandle = $args['blueprint'] ?? $existing?->blueprintHandle();
        $blueprint = $this->blueprints->forCollection($model, is_string($blueprintHandle) ? $blueprintHandle : null);

        $flat = is_array($args['data'] ?? null) ? $args['data'] : [];

        if ($existing) {
            $flat['slug'] ??= $existing->slug();
            if ($model->dated() && ! array_key_exists('date', $flat)) {
                $flat['date'] = $existing->date()?->format('Y-m-d H:i:s');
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
            throw new UserError(json_encode(['validation' => $validator->errors()->toArray()]) ?: 'Validation failed.');
        }

        $data = $blueprint->process($flat);
        $slug = (string) ($data['slug'] ?? $existing?->slug() ?? '');
        unset($data['slug']);

        $date = null;
        if ($model->dated()) {
            $rawDate = $data['date'] ?? $existing?->date();
            unset($data['date']);
            if ($rawDate) {
                $date = $rawDate instanceof \DateTimeInterface
                    ? \Illuminate\Support\Carbon::instance(\DateTimeImmutable::createFromInterface($rawDate))
                    : \Illuminate\Support\Carbon::parse((string) $rawDate);
            }
        }

        $status = (string) ($args['status'] ?? $existing?->status() ?? Entry::DRAFT);
        $site = (string) ($args['site'] ?? $existing?->site() ?? $this->sites->current()->handle());

        if ($slug === '') {
            throw new UserError(json_encode(['validation' => ['slug' => ['The slug field is required.']]]) ?: 'Slug required.');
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

    private function recordRevision(Request $request, Entry $entry): void
    {
        if (! config('crom.revisions.enabled', true)) {
            return;
        }
        $collection = $this->collections->find($entry->collectionHandle());
        if ($collection && ! $collection->revisionsEnabled()) {
            return;
        }
        $this->revisions->record($entry, 'save', null, $this->gate->user($request));
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{id: mixed, resource: string, title: string, url: ?string, values: array}
     */
    private function createResource(array $args, Request $request, SchemaBuilder $schema): array
    {
        $this->authorizeWrite($request, 'resources');
        $resource = $this->findWritableResource((string) $args['resource']);
        $data = $this->validatedResourcePayload($args, $resource);
        $model = $resource->newModel();
        $this->resourceWriter()->save($resource, $model, $data);

        return $schema->serializeResource($resource, $model->fresh());
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{id: mixed, resource: string, title: string, url: ?string, values: array}
     */
    private function updateResource(array $args, Request $request, SchemaBuilder $schema): array
    {
        $this->authorizeWrite($request, 'resources');
        $resource = $this->findWritableResource((string) $args['resource']);
        $model = $resource->find($args['id']) ?? throw new UserError('Resource record not found.');
        $data = $this->validatedResourcePayload($args, $resource, $model);
        $this->resourceWriter()->save($resource, $model, $data);

        return $schema->serializeResource($resource, $model->fresh());
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function deleteResource(array $args, Request $request): bool
    {
        $this->authorizeWrite($request, 'resources');
        $resource = $this->findWritableResource((string) $args['resource']);
        $model = $resource->find($args['id']) ?? throw new UserError('Resource record not found.');
        $this->resourceWriter()->delete($resource, $model);

        return true;
    }

    private function findWritableResource(string $handle): Resource
    {
        $resource = $this->resources()->find($handle) ?? throw new UserError('Resource not found.');
        if ($resource->readOnly()) {
            throw new UserError('Resource is read-only.');
        }

        return $resource;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function validatedResourcePayload(array $args, Resource $resource, ?Model $existing = null): array
    {
        $blueprint = $resource->blueprint();
        $input = is_array($args['data'] ?? null) ? $args['data'] : [];
        $pre = $existing
            ? $blueprint->preProcess($this->resourceWriter()->extract($resource, $existing))
            : $blueprint->preProcess([]);
        $merged = array_replace_recursive($pre, $input);
        $rules = $blueprint->rules($merged, '');
        $validator = Validator::make($merged, $rules, [], $blueprint->attributes(''));
        if ($validator->fails()) {
            throw new UserError(json_encode(['validation' => $validator->errors()->toArray()]) ?: 'Validation failed.');
        }

        return $blueprint->process($merged);
    }
}
