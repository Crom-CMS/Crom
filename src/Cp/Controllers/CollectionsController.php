<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\Homepage;
use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Cp\Support\EntryTree;
use Crom\Index\EntryIndex;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Collection listing, creation, configuration, deletion, entry list / page tree, and tree saving.
 */
class CollectionsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly EntryRepository $entries,
        private readonly Homepage $homepage,
    ) {}

    public function index(): View
    {
        $user = Auth::guard('crom')->user();
        $visible = $this->collections->all()->filter(
            fn (Collection $collection) => $user instanceof User && $user->can('collections.'.$collection->handle().'.view'),
        );

        return view('crom::cp.collections.index', [
            'collections' => $visible,
            'canCreate' => $user instanceof User && $user->can('collections'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('collections');
        $data = $this->validateBasics($request);
        $handle = $this->handleFrom($data);

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->collections->find($handle)) {
            return back()->withErrors(['handle' => __('A collection with this handle already exists, or the handle is invalid.')])->withInput();
        }

        $config = ['title' => $data['title']];

        if ($handle === 'pages') {
            $config += [
                'route' => '/{parent_uri}/{slug}',
                'structured' => true,
                'root' => true,
            ];
        } else {
            $route = trim((string) ($data['route'] ?? ''));

            if ($route !== '') {
                $config['route'] = $this->normalizeRoute($route);
            }
        }

        $this->collections->save(Collection::make($handle, $config));

        $message = $handle === 'pages'
            ? __('Pages collection created. Its entries are the site’s pages, with a homepage at /.')
            : __('Collection created.');

        return redirect()->route('crom.collections.show', $handle)->with('crom.status', $message);
    }

    public function show(Request $request, string $collection, EntryTree $tree): View
    {
        $this->authorize('collections.'.$collection.'.view');
        $collection = $this->find($collection);
        $view = $collection->structured() && $request->query('view') !== 'list' ? 'tree' : 'list';

        return view('crom::cp.collections.show', [
            'collection' => $collection,
            'view' => $view,
            'tree' => $view === 'tree' ? $this->treeData($tree->build($collection), $collection) : [],
            'canConfigure' => $this->canConfigure($collection->handle()),
            'canSetHomepage' => $collection->expectsRoot() && $collection->structured() && $this->can('collections.'.$collection->handle().'.edit'),
        ]);
    }

    public function update(Request $request, string $collection): RedirectResponse
    {
        $this->authorizeConfigure($collection);
        $model = $this->find($collection);
        $data = $this->validateBasics($request, false);
        $data['dated'] = $request->boolean('dated');
        $data['structured'] = $model->handle() === 'pages' || $request->boolean('structured');
        $data['root'] = $model->handle() === 'pages' || ($data['structured'] && $request->boolean('root'));
        $data['template'] = $request->input('template');

        $this->collections->save(Collection::make($model->handle(), $this->config($model, $data)));
        $this->entries->rebuild($model->handle());

        return redirect()->route('crom.collections.show', $model->handle())->with('crom.status', __('Collection saved.'));
    }

    public function destroy(string $collection): RedirectResponse
    {
        $this->authorizeConfigure($collection);
        $model = $this->find($collection);

        foreach ($this->entries->query()->whereSite('*')->whereCollection($model->handle())->get() as $entry) {
            $this->entries->delete($entry);
        }

        $this->collections->delete($model);
        app(EntryIndex::class)->forgetCollection($model->handle());

        return redirect()->route('crom.collections.index')->with('crom.status', __('Collection deleted.'));
    }

    public function setHome(Request $request, string $collection): RedirectResponse
    {
        $this->authorize('collections.'.$collection.'.edit');
        $model = $this->find($collection);
        abort_unless($model->expectsRoot() && $model->structured(), 404);

        $data = $request->validate(['entry' => ['required', 'string']]);
        $entry = $this->entries->find($data['entry']);
        abort_unless($entry && $entry->collectionHandle() === $model->handle(), 404);

        $this->homepage->assign($model, $entry);

        return back()->with('crom.status', __('Homepage updated.'));
    }

    public function saveTree(Request $request, string $collection, EntryTree $tree): JsonResponse
    {
        $this->authorize('collections.'.$collection.'.edit');
        $collection = $this->find($collection);
        abort_unless($collection->structured(), 404);

        $data = $request->validate(['tree' => ['present', 'array']]);
        $saved = $tree->save($collection, $data['tree']);

        return response()->json([
            'saved' => $saved,
            'message' => __('Page order saved.'),
            'tree' => $this->treeData($tree->build($collection), $collection),
        ]);
    }

    private function find(string $handle): Collection
    {
        return $this->collections->find($handle) ?? abort(404);
    }

    /**
     * @param  array<int, array{entry: Entry, children: array}>  $branches
     * @return array<int, array<string, mixed>>
     */
    private function treeData(array $branches, Collection $collection): array
    {
        return array_map(fn (array $branch) => [
            'id' => $branch['entry']->id(),
            'title' => $branch['entry']->title(),
            'status' => $branch['entry']->status(),
            'url' => $branch['entry']->url(),
            'home' => $branch['entry']->uri() === '/',
            'edit_url' => route('crom.entries.edit', [$collection->handle(), $branch['entry']->id()]),
            'children' => $this->treeData($branch['children'], $collection),
        ], $branches);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBasics(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => $creating ? ['nullable', 'string', 'max:60'] : ['prohibited'],
            'route' => ['nullable', 'string', 'max:200', 'regex:#^/?(\{[a-z0-9_]+\}|[A-Za-z0-9_\-])+(?:/(\{[a-z0-9_]+\}|[A-Za-z0-9_\-])+)*$#'],
            'template' => ['nullable', 'string', 'max:120', 'regex:#^[A-Za-z0-9_./\-]+$#'],
        ], [
            'route.regex' => __('The route may only contain letters, numbers, slashes and placeholders like {slug}.'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleFrom(array $data): string
    {
        $handle = strtolower(trim((string) ($data['handle'] ?? '')));

        if ($handle === '') {
            $handle = Str::snake(Str::slug((string) $data['title'], '_'));
        }

        return $handle;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function config(Collection $collection, array $data): array
    {
        $config = $collection->config();
        $pages = $collection->handle() === 'pages';
        $config['title'] = $data['title'];
        $config['dated'] = (bool) $data['dated'];
        $config['structured'] = (bool) $data['structured'];

        if ($data['root']) {
            $config['root'] = true;
        } else {
            $config['root'] = false;
            unset($config['home']);
        }

        $route = trim((string) ($data['route'] ?? ''));

        if ($route === '') {
            if ($pages) {
                $config['route'] = '/{parent_uri}/{slug}';
            } else {
                unset($config['route']);
            }
        } else {
            $config['route'] = $this->normalizeRoute($route);
        }

        $template = trim((string) ($data['template'] ?? ''));

        if ($template === '') {
            unset($config['template']);
        } else {
            $config['template'] = $template;
        }

        return $config;
    }

    private function normalizeRoute(string $route): string
    {
        $route = trim($route);

        if ($route === '' || str_starts_with($route, '/') || str_starts_with($route, '{')) {
            return str_starts_with($route, '{') ? '/'.$route : $route;
        }

        return '/'.$route;
    }

    private function authorizeConfigure(string $handle): void
    {
        abort_unless($this->canConfigure($handle), 403);
    }

    private function canConfigure(string $handle): bool
    {
        return $this->can('collections') || $this->can('collections.'.$handle);
    }

    private function can(string $ability): bool
    {
        $user = Auth::guard('crom')->user();

        return $user instanceof User && $user->can($ability);
    }
}
