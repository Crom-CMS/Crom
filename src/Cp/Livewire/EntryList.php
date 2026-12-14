<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\Homepage;
use Crom\Content\User;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\UserPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Searchable, sortable, paginated entry list with bulk actions, columns and saved filters.
 */
class EntryList extends CpComponent
{
    use WithPagination;

    public const SORTABLE = ['title', 'status', 'date', 'updated_at', 'slug', 'order'];

    #[Locked]
    public string $collection;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: '')]
    public string $direction = '';

    /** @var array<int, string> */
    public array $selected = [];

    /** @var array<int, string> */
    public array $visibleColumns = [];

    public string $filterName = '';

    public int $perPage = 25;

    public function mount(string $collection): void
    {
        $this->collection = $collection;
        $this->collectionModel();
        $this->authorizeAbility('collections.'.$collection.'.view');
        $this->visibleColumns = $this->preferences()->columnsFor(
            $this->userId(),
            $collection,
            $this->defaultColumns(),
        );
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }

        [$current, $direction] = $this->currentSort();
        $this->sort = $field;
        $this->direction = $current === $field && $direction === 'asc' ? 'desc' : 'asc';
    }

    public function toggleColumn(string $column): void
    {
        if (! in_array($column, UserPreferences::ENTRY_COLUMNS, true) || $column === 'title') {
            return;
        }

        if (in_array($column, $this->visibleColumns, true)) {
            $this->visibleColumns = array_values(array_filter($this->visibleColumns, fn ($c) => $c !== $column));
        } else {
            $this->visibleColumns[] = $column;
        }

        $this->preferences()->put($this->userId(), [
            'columns' => [$this->collection => $this->visibleColumns],
        ]);
    }

    public function saveFilter(): void
    {
        $name = trim($this->filterName);

        if ($name === '') {
            $this->addError('filterName', __('Give this filter a name.'));

            return;
        }

        $filters = $this->preferences()->filtersFor($this->userId(), $this->collection);
        $filters = array_values(array_filter($filters, fn ($f) => $f['name'] !== $name));
        $filters[] = [
            'name' => $name,
            'search' => $this->search,
            'status' => $this->status,
            'sort' => $this->sort,
            'direction' => $this->direction,
        ];

        $this->preferences()->put($this->userId(), [
            'filters' => [$this->collection => $filters],
        ]);
        $this->filterName = '';
        $this->resetErrorBag('filterName');
        $this->toast(__('Filter saved.'));
    }

    public function applyFilter(string $name): void
    {
        foreach ($this->preferences()->filtersFor($this->userId(), $this->collection) as $filter) {
            if ($filter['name'] !== $name) {
                continue;
            }

            $this->search = $filter['search'];
            $this->status = $filter['status'];
            $this->sort = $filter['sort'];
            $this->direction = $filter['direction'];
            $this->resetPage();

            return;
        }
    }

    public function deleteFilter(string $name): void
    {
        $filters = array_values(array_filter(
            $this->preferences()->filtersFor($this->userId(), $this->collection),
            fn ($f) => $f['name'] !== $name,
        ));

        $this->preferences()->put($this->userId(), [
            'filters' => [$this->collection => $filters],
        ]);
        $this->toast(__('Filter deleted.'));
    }

    public function bulk(string $action): void
    {
        $ability = match ($action) {
            'publish', 'unpublish' => 'publish',
            'delete' => 'delete',
            default => 'edit',
        };
        $this->authorizeAbility('collections.'.$this->collection.'.'.$ability);

        $repository = app(EntryRepository::class);
        $count = 0;

        foreach ($repository->findMany(array_values(array_filter($this->selected, 'is_string'))) as $entry) {
            if ($entry->collectionHandle() !== $this->collection) {
                continue;
            }

            match ($action) {
                'publish' => $repository->save($entry->publish()),
                'unpublish' => $repository->save($entry->unpublish()),
                'delete' => $repository->delete($entry),
                default => null,
            };

            $count++;
        }

        $this->selected = [];
        $this->toast(trans_choice('{1} :count entry updated.|[2,*] :count entries updated.', $count, ['count' => $count]));
    }

    public function setHomepage(string $id): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.edit');
        $collection = $this->collectionModel();
        abort_unless($collection->expectsRoot() && $collection->structured(), 404);

        $entry = app(EntryRepository::class)->find($id);
        abort_unless($entry && $entry->collectionHandle() === $this->collection, 404);

        app(Homepage::class)->assign($collection, $entry);
        $this->toast(__('Homepage updated.'));
    }

    public function render(): View
    {
        $collection = $this->collectionModel();
        [$sort, $direction] = $this->currentSort();

        $query = app(EntryRepository::class)->query()->whereCollection($collection->handle());

        if (trim($this->search) !== '') {
            // Title-only LIKE on the primary query (avoids loading every match into memory twice).
            $query->where('title', 'like', '%'.trim($this->search).'%');
        }

        if (in_array($this->status, [Entry::PUBLISHED, Entry::DRAFT], true)) {
            $query->where('status', $this->status);
        }

        $entries = $query->orderBy($sort, $direction)->paginate($this->perPage, $this->getPage());
        $user = Auth::guard('crom')->user();

        return view('crom::cp.livewire.entry-list', [
            'collectionModel' => $collection,
            'canSetHomepage' => $collection->expectsRoot() && $collection->structured()
                && $user instanceof User && $user->can('collections.'.$collection->handle().'.edit'),
            'entries' => $entries,
            'currentSort' => $sort,
            'currentDirection' => $direction,
            'savedFilters' => $this->preferences()->filtersFor($this->userId(), $this->collection),
            'allColumns' => UserPreferences::ENTRY_COLUMNS,
            'thumbnails' => $this->thumbnails($collection, $entries->getCollection()),
        ]);
    }

    /**
     * Small cropped image URLs keyed by entry id, from the collection's listing thumbnail field.
     *
     * @param  iterable<Entry>  $entries
     * @return array<string, string>|null null when the collection has no thumbnail field
     */
    private function thumbnails(Collection $collection, iterable $entries): ?array
    {
        $field = $collection->listingThumbnail();

        if ($field === null) {
            return null;
        }

        $assets = app(AssetRepository::class);
        $urls = [];

        foreach ($entries as $entry) {
            $value = $entry->get($field);
            $path = is_array($value) ? ($value[0] ?? null) : $value;

            if (! is_string($path) || $path === '') {
                continue;
            }

            $asset = $assets->find($path);

            if ($asset && $asset->isImage()) {
                $urls[(string) $entry->id()] = $asset->manipulate(['w' => 64, 'h' => 64, 'fit' => 'crop']);
            }
        }

        return $urls;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function currentSort(): array
    {
        if (in_array($this->sort, self::SORTABLE, true)) {
            return [$this->sort, $this->direction === 'desc' ? 'desc' : 'asc'];
        }

        return $this->collectionModel()->sort();
    }

    private function collectionModel(): Collection
    {
        return app(CollectionRepository::class)->find($this->collection) ?? abort(404);
    }

    /**
     * @return list<string>
     */
    private function defaultColumns(): array
    {
        $columns = ['title', 'status'];
        $columns[] = $this->collectionModel()->dated() ? 'date' : 'slug';
        $columns[] = 'updated_at';

        return $columns;
    }

    private function preferences(): UserPreferences
    {
        return app(UserPreferences::class);
    }

    private function userId(): string
    {
        $user = Auth::guard('crom')->user();

        return $user instanceof User && $user->id() ? $user->id() : 'guest';
    }
}
