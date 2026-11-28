<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Content\User;
use Crom\Cp\UserPreferences;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Searchable, sortable, filterable, paginated resource listing with bulk delete.
 */
class ResourceList extends CpComponent
{
    use WithPagination;

    #[Locked]
    public string $resource;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $sort = '';

    #[Url(except: '')]
    public string $direction = '';

    /**
     * Blueprint-derived listing filters, keyed by field handle (URL-persisted).
     *
     * @var array<string, string>
     */
    #[Url]
    public array $filters = [];

    /** @var array<int, string|int> */
    public array $selected = [];

    public string $filterName = '';

    public int $perPage = 25;

    public function mount(string $resource): void
    {
        $this->resource = $resource;
        $this->authorizeAbility('resources.'.$resource.'.view');
        $this->resourceModel();
        $this->filters = $this->sanitizeFilters($this->filters);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilters(): void
    {
        $this->filters = $this->sanitizeFilters($this->filters);
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->resourceModel()->listingColumns(), true)) {
            return;
        }

        [$current, $direction] = $this->currentSort();
        $this->sort = $field;
        $this->direction = $current === $field && $direction === 'asc' ? 'desc' : 'asc';
    }

    public function saveFilter(): void
    {
        $name = trim($this->filterName);

        if ($name === '') {
            $this->addError('filterName', __('Give this filter a name.'));

            return;
        }

        $key = UserPreferences::resourceFilterKey($this->resource);
        $filters = $this->preferences()->filtersFor($this->userId(), $key);
        $filters = array_values(array_filter($filters, fn ($f) => $f['name'] !== $name));
        $filters[] = [
            'name' => $name,
            'search' => $this->search,
            'status' => '',
            'sort' => $this->sort,
            'direction' => $this->direction,
            'filters' => $this->sanitizeFilters($this->filters),
        ];

        $this->preferences()->put($this->userId(), [
            'filters' => [$key => $filters],
        ]);
        $this->filterName = '';
        $this->resetErrorBag('filterName');
        $this->toast(__('Filter saved.'));
    }

    public function applyFilter(string $name): void
    {
        $key = UserPreferences::resourceFilterKey($this->resource);

        foreach ($this->preferences()->filtersFor($this->userId(), $key) as $filter) {
            if ($filter['name'] !== $name) {
                continue;
            }

            $this->search = $filter['search'];
            $this->sort = $filter['sort'];
            $this->direction = $filter['direction'];
            $this->filters = $this->sanitizeFilters($filter['filters'] ?? []);
            $this->resetPage();

            return;
        }
    }

    public function deleteFilter(string $name): void
    {
        $key = UserPreferences::resourceFilterKey($this->resource);
        $filters = array_values(array_filter(
            $this->preferences()->filtersFor($this->userId(), $key),
            fn ($f) => $f['name'] !== $name,
        ));

        $this->preferences()->put($this->userId(), [
            'filters' => [$key => $filters],
        ]);
        $this->toast(__('Filter deleted.'));
    }

    public function bulk(string $action): void
    {
        if ($action !== 'delete') {
            return;
        }

        $this->authorizeAbility('resources.'.$this->resource.'.delete');
        abort_if($this->resourceModel()->readOnly(), 403);

        $resource = $this->resourceModel();
        $writer = app(ResourceWriter::class);
        $count = 0;

        foreach ($this->selected as $id) {
            $model = $resource->find($id);
            if ($model) {
                $writer->delete($resource, $model);
                $count++;
            }
        }

        $this->selected = [];
        $this->toast(trans_choice('{1} :count item deleted.|[2,*] :count items deleted.', $count, ['count' => $count]));
    }

    public function render(): View
    {
        $resource = $this->resourceModel();
        [$sort, $direction] = $this->currentSort();
        $query = $this->filteredQuery($resource);

        $query->orderBy($sort, $direction);

        $key = UserPreferences::resourceFilterKey($this->resource);

        return view('crom::cp.livewire.resource-list', [
            'resourceModel' => $resource,
            'items' => $query->paginate($this->perPage),
            'currentSort' => $sort,
            'currentDirection' => $direction,
            'columns' => $resource->listingColumns(),
            'filterable' => $resource->filterableFields(),
            'savedFilters' => $this->preferences()->filtersFor($this->userId(), $key),
        ]);
    }

    private function filteredQuery(Resource $resource): Builder
    {
        $query = $resource->query();
        $term = trim($this->search);

        if ($term !== '') {
            $fields = $resource->searchFields();
            $query->where(function (Builder $q) use ($fields, $term) {
                foreach ($fields as $i => $field) {
                    $method = $i === 0 ? 'where' : 'orWhere';
                    if (str_contains($field, '.')) {
                        [$col, $path] = explode('.', $field, 2);
                        $q->{$method}($col.'->'.$path, 'like', '%'.$term.'%');
                    } else {
                        $q->{$method}($field, 'like', '%'.$term.'%');
                    }
                }
            });
        }

        $allowed = collect($resource->filterableFields())->keyBy('handle');

        foreach ($this->sanitizeFilters($this->filters) as $handle => $value) {
            $meta = $allowed->get($handle);
            if ($meta === null || $value === '') {
                continue;
            }

            $column = str_contains($handle, '.')
                ? str_replace('.', '->', $handle)
                : $handle;

            if ($meta['type'] === 'toggle') {
                $query->where($column, filter_var($value, FILTER_VALIDATE_BOOLEAN) || $value === '1');

                continue;
            }

            if ($meta['type'] === 'date') {
                $query->whereDate($column, $value);

                continue;
            }

            $query->where($column, $value);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    private function sanitizeFilters(array $filters): array
    {
        $allowed = array_column($this->resourceModel()->filterableFields(), 'handle');
        $out = [];

        foreach ($filters as $handle => $value) {
            if (! is_string($handle) || ! in_array($handle, $allowed, true)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $out[$handle] = is_scalar($value) ? (string) $value : '';
        }

        return $out;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function currentSort(): array
    {
        $resource = $this->resourceModel();
        $columns = $resource->listingColumns();

        if (in_array($this->sort, $columns, true)) {
            return [$this->sort, $this->direction === 'desc' ? 'desc' : 'asc'];
        }

        $default = $resource->listingSort();
        $field = $default;
        $dir = 'asc';

        if (str_contains($default, ':')) {
            [$field, $dir] = explode(':', $default, 2);
        }

        return [$field, strtolower($dir) === 'desc' ? 'desc' : 'asc'];
    }

    private function resourceModel(): Resource
    {
        return app(ResourceManager::class)->find($this->resource) ?? abort(404);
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
