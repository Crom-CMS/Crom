<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pages hosting the Livewire entry editor, plus the entry search used by the "entries" fieldtype.
 */
class EntriesController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly EntryRepository $entries,
    ) {}

    public function create(Request $request, string $collection): View
    {
        $this->authorize('collections.'.$collection.'.create');
        $collection = $this->collections->find($collection) ?? abort(404);
        $blueprint = (string) $request->query('blueprint', $collection->defaultBlueprint());

        return view('crom::cp.entries.edit', [
            'collection' => $collection,
            'entry' => null,
            'blueprint' => in_array($blueprint, $collection->blueprintHandles(), true) ? $blueprint : $collection->defaultBlueprint(),
            'parent' => $request->query('parent'),
        ]);
    }

    public function edit(string $collection, string $entry): View
    {
        $this->authorize('collections.'.$collection.'.edit');
        $collection = $this->collections->find($collection) ?? abort(404);
        $model = $this->entries->find($entry);

        abort_if(! $model || $model->collectionHandle() !== $collection->handle(), 404);

        return view('crom::cp.entries.edit', [
            'collection' => $collection,
            'entry' => $model,
            'blueprint' => $model->blueprint()->handle(),
            'parent' => null,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $this->authorize('cp');
        $query = $this->entries->query();
        $collections = array_values(array_filter((array) $request->query('collections', []), 'is_string'));

        if ($collections !== []) {
            $query->whereCollection($collections);
        }

        if ($term = trim((string) $request->query('q', ''))) {
            $query->where('title', 'like', '%'.$term.'%');
        }

        return response()->json($query->orderBy('title')->limit(20)->get()->map(fn (Entry $entry) => [
            'id' => $entry->id(),
            'title' => $entry->title(),
            'collection' => $entry->collectionHandle(),
            'status' => $entry->status(),
        ])->values());
    }
}
