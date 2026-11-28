<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Collection;
use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Cp\Support\EntryTree;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Collection listing, per-collection entry list / page tree, and tree saving.
 */
class CollectionsController
{
    use AuthorizesPermission;

    public function __construct(private readonly CollectionRepository $collections) {}

    public function index(): View
    {
        $user = Auth::guard('crom')->user();
        $visible = $this->collections->all()->filter(
            fn (Collection $collection) => $user instanceof User && $user->can('collections.'.$collection->handle().'.view'),
        );

        return view('crom::cp.collections.index', ['collections' => $visible]);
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
        ]);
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

    private function treeData(array $branches, Collection $collection): array
    {
        return array_map(fn (array $branch) => [
            'id' => $branch['entry']->id(),
            'title' => $branch['entry']->title(),
            'status' => $branch['entry']->status(),
            'url' => $branch['entry']->url(),
            'edit_url' => route('crom.entries.edit', [$collection->handle(), $branch['entry']->id()]),
            'children' => $this->treeData($branch['children'], $collection),
        ], $branches);
    }
}
