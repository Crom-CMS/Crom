<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\BlueprintSchema;
use Crom\Content\Collection;
use Crom\Content\Taxonomy;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\FormRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Forms\Form;
use Crom\Resources\ResourceManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lists and edits blueprints. Owners: "collections/{collection}/{blueprint}", "taxonomies/{taxonomy}",
 * "globals/{global}", "forms/{form}" and "resources/{resource}".
 */
class BlueprintsController
{
    use AuthorizesPermission;

    public const OWNER_TYPES = ['collections', 'taxonomies', 'globals', 'forms', 'resources'];

    public function __construct(
        private readonly BlueprintRepository $blueprints,
        private readonly BlueprintSchema $schema,
        private readonly CollectionRepository $collections,
        private readonly GlobalRepository $globals,
        private readonly TaxonomyRepository $taxonomies,
        private readonly FormRepository $forms,
        private readonly ResourceManager $resources,
    ) {}

    public function index(): View
    {
        $this->authorize('blueprints');
        $groups = [
            'collections' => $this->collections->all()->map(fn (Collection $collection) => [
                'title' => $collection->title(),
                'handle' => $collection->handle(),
                'blueprints' => array_map(fn (string $handle) => [
                    'handle' => $handle,
                    'title' => $this->blueprints->forCollection($collection, $handle)->title(),
                    'url' => route('crom.blueprints.edit', ['collections', $collection->handle(), $handle]),
                ], $collection->blueprintHandles()),
            ])->values()->all(),
            'taxonomies' => $this->taxonomies->all()->map(fn (Taxonomy $taxonomy) => [
                'title' => $taxonomy->title(),
                'handle' => $taxonomy->handle(),
                'url' => route('crom.blueprints.edit', ['taxonomies', $taxonomy->handle(), $taxonomy->handle()]),
            ])->values()->all(),
            'globals' => $this->globals->all()->map(fn ($global) => [
                'title' => $global->title(),
                'handle' => $global->handle(),
                'url' => route('crom.blueprints.edit', ['globals', $global->handle(), $global->blueprintHandle()]),
            ])->values()->all(),
            'forms' => $this->forms->all()->map(fn (Form $form) => [
                'title' => $form->title(),
                'handle' => $form->handle(),
                'url' => route('crom.blueprints.edit', ['forms', $form->handle(), $form->handle()]),
            ])->values()->all(),
            'resources' => $this->resources->all()->map(fn ($resource) => [
                'title' => $resource->title(),
                'handle' => $resource->handle(),
                'url' => route('crom.blueprints.edit', ['resources', $resource->handle(), $resource->blueprintHandle()]),
            ])->values()->all(),
        ];

        return view('crom::cp.blueprints.index', ['groups' => $groups]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('blueprints');
        $data = $request->validate([
            'collection' => ['required', 'string'],
            'title' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
        ]);

        $collection = $this->collections->find($data['collection']) ?? abort(404);
        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));
        $handles = $collection->blueprintHandles();

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || in_array($handle, $handles, true)) {
            return back()->withErrors(['handle' => __('The collection already has a blueprint with this handle, or the handle is invalid.')])->withInput();
        }

        $this->blueprints->write("collections/{$collection->handle()}/{$handle}", [
            'title' => $data['title'],
            'tabs' => ['main' => ['title' => __('Content'), 'fields' => [
                ['handle' => 'title', 'field' => ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]],
            ]]],
        ]);

        $collection->set('blueprints', [...$handles, $handle])->save();

        return redirect()->route('crom.blueprints.edit', ['collections', $collection->handle(), $handle])
            ->with('crom.status', __('Blueprint created.'));
    }

    public function edit(string $type, string $owner, string $handle): View
    {
        $this->authorize('blueprints');
        [$key, $contents, $title, $back, $collection] = $this->resolve($type, $owner, $handle);

        return view('crom::cp.blueprints.edit', [
            'title' => $title,
            'back' => $back,
            'state' => $this->schema->toEditor($contents, true, $collection ? true : null),
            'fieldtypes' => $type === 'forms'
                ? array_values(array_filter($this->schema->fieldtypes(), fn (array $fieldtype) => in_array($fieldtype['handle'], Form::FIELDTYPES, true)))
                : $this->schema->fieldtypes(),
            'fieldsets' => $this->blueprints->fieldsetHandles(),
            'saveUrl' => route('crom.blueprints.update', [$type, $owner, $handle]),
            'note' => match ($type) {
                'collections' => __('Crom adds title, slug, date (dated collections) and the SEO tab automatically when they are missing.'),
                'taxonomies' => __('Crom adds the title and slug fields automatically when they are missing.'),
                'forms' => __('Visitors fill in these fields in the order shown. Use validation rules such as required or max:500 to check their answers.'),
                default => null,
            },
            'deleteUrl' => $collection && count($collection->blueprintHandles()) > 1
                ? route('crom.blueprints.destroy', [$type, $owner, $handle])
                : null,
            'key' => $key,
        ]);
    }

    public function update(Request $request, string $type, string $owner, string $handle): JsonResponse
    {
        $this->authorize('blueprints');
        [$key, $contents, , , $collection] = $this->resolve($type, $owner, $handle);

        $updated = $this->schema->fromEditor(
            (array) $request->input('blueprint', []),
            $contents,
            true,
            $this->blueprints->fieldsetHandles(),
        );

        $this->blueprints->write($key, $updated);
        app(\Crom\Git\GitManager::class)->queue(new \Crom\Git\PendingChange(
            'Updated',
            'blueprint',
            $handle,
            auth('crom')->user()?->name() ?: 'system',
        ));

        return response()->json([
            'message' => __('Blueprint saved.'),
            'blueprint' => $this->schema->toEditor((array) $this->blueprints->raw($key), true, $collection ? true : null),
        ]);
    }

    public function destroy(string $type, string $owner, string $handle): RedirectResponse
    {
        $this->authorize('blueprints');
        [$key, , , , $collection] = $this->resolve($type, $owner, $handle);
        abort_unless($collection !== null, 404);

        $remaining = array_values(array_diff($collection->blueprintHandles(), [$handle]));

        if ($remaining === []) {
            return back()->withErrors(['user' => __('A collection needs at least one blueprint.')]);
        }

        $collection->set('blueprints', $remaining)->save();
        $this->blueprints->remove($key);

        return redirect()->route('crom.blueprints.index')->with('crom.status', __('Blueprint deleted.'));
    }

    /**
     * @return array{0: string, 1: array, 2: string, 3: array, 4: ?Collection}
     */
    private function resolve(string $type, string $owner, string $handle): array
    {
        abort_unless(in_array($type, self::OWNER_TYPES, true), 404);

        if ($type === 'taxonomies') {
            $taxonomy = $this->taxonomies->find($owner) ?? abort(404);
            abort_unless($taxonomy->handle() === $handle, 404);
            $key = 'taxonomies/'.$handle;

            return [
                $key,
                $this->blueprints->raw($key) ?? BlueprintRepository::defaultTermBlueprint($taxonomy->title()),
                $taxonomy->title(),
                ['url' => route('crom.taxonomies.show', $handle), 'label' => $taxonomy->title()],
                null,
            ];
        }

        if ($type === 'forms') {
            $form = $this->forms->find($owner) ?? abort(404);
            abort_unless($form->handle() === $handle, 404);
            $key = 'forms/'.$handle;

            return [
                $key,
                $this->blueprints->raw($key) ?? BlueprintRepository::defaultFormBlueprint($form->title()),
                $form->title(),
                ['url' => route('crom.forms.show', $handle), 'label' => $form->title()],
                null,
            ];
        }

        if ($type === 'resources') {
            $resource = $this->resources->find($owner) ?? abort(404);
            abort_unless($resource->blueprintHandle() === $handle, 404);
            $key = 'resources/'.$handle;

            return [
                $key,
                $this->blueprints->raw($key) ?? BlueprintRepository::defaultResourceBlueprint($resource->title(), $resource->titleField()),
                $resource->title(),
                ['url' => route('crom.resources.show', $resource->handle()), 'label' => $resource->title()],
                null,
            ];
        }

        if ($type === 'globals') {
            $global = $this->globals->find($owner) ?? abort(404);
            abort_unless($global->blueprintHandle() === $handle, 404);
            $key = 'globals/'.$handle;

            return [
                $key,
                $this->blueprints->raw($key) ?? ['title' => $global->title(), 'fields' => []],
                $global->title(),
                ['url' => route('crom.globals.edit', $global->handle()), 'label' => $global->title()],
                null,
            ];
        }

        $collection = $this->collections->find($owner) ?? abort(404);
        abort_unless(in_array($handle, $collection->blueprintHandles(), true), 404);
        $key = "collections/{$owner}/{$handle}";

        return [
            $key,
            $this->blueprints->raw($key) ?? [
                'title' => Str::headline($handle),
                'tabs' => ['main' => ['title' => __('Content'), 'fields' => [
                    ['handle' => 'title', 'field' => ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]],
                    ['handle' => 'content', 'field' => ['type' => 'markdown', 'display' => __('Content')]],
                ]]],
            ],
            $collection->title().' · '.$this->blueprints->forCollection($collection, $handle)->title(),
            ['url' => route('crom.blueprints.index'), 'label' => __('Blueprints')],
            $collection,
        ];
    }
}
