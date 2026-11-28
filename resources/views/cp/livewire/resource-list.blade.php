<div class="card">
    <div class="flex flex-wrap items-center gap-3 border-b border-zinc-200 p-4 dark:border-zinc-800">
        <div class="relative min-w-[12rem] flex-1">
            <label for="resource-search" class="sr-only">{{ __('Search') }}</label>
            <x-crom::icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" />
            <input id="resource-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search…') }}" class="input pl-9">
        </div>
        @foreach ($filterable as $filter)
            @if ($filter['type'] === 'date')
                <label for="resource-filter-{{ $filter['handle'] }}" class="sr-only">{{ $filter['display'] }}</label>
                <input id="resource-filter-{{ $filter['handle'] }}" type="date" wire:model.live="filters.{{ $filter['handle'] }}" class="input w-auto" title="{{ $filter['display'] }}">
            @else
                <label for="resource-filter-{{ $filter['handle'] }}" class="sr-only">{{ $filter['display'] }}</label>
                <select id="resource-filter-{{ $filter['handle'] }}" wire:model.live="filters.{{ $filter['handle'] }}" class="input w-auto">
                    <option value="">{{ $filter['display'] }}</option>
                    @foreach ($filter['options'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            @endif
        @endforeach
    </div>

    @if (count($filterable) || count($savedFilters))
        <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-2 text-sm dark:border-zinc-800">
            <span class="text-zinc-500">{{ __('Filters') }}:</span>
            @foreach ($savedFilters as $filter)
                <button type="button" wire:click="applyFilter(@js($filter['name']))" class="btn btn-ghost btn-sm">{{ $filter['name'] }}</button>
                <button type="button" wire:click="deleteFilter(@js($filter['name']))" class="icon-btn text-zinc-400 hover:text-red-600" aria-label="{{ __('Delete filter :name', ['name' => $filter['name']]) }}">&times;</button>
            @endforeach
            <div class="ml-auto flex items-center gap-2">
                <input type="text" wire:model="filterName" class="input w-40 py-1.5" placeholder="{{ __('Filter name') }}" maxlength="40">
                <button type="button" wire:click="saveFilter" class="btn btn-secondary btn-sm">{{ __('Save filter') }}</button>
            </div>
            @error('filterName') <p class="w-full error">{{ $message }}</p> @enderror
        </div>
    @endif

    @if (count($selected) && ! $resourceModel->readOnly())
        <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 bg-accent-50 px-4 py-2 text-sm dark:border-zinc-800 dark:bg-accent-950/40" role="region" aria-label="{{ __('Bulk actions') }}">
            <span class="font-medium text-accent-900 dark:text-accent-200">{{ trans_choice(':count selected|:count selected', count($selected), ['count' => count($selected)]) }}</span>
            <button type="button" wire:click="bulk('delete')" wire:confirm="{{ __('Delete the selected items? This cannot be undone.') }}" class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">{{ __('Clear') }}</button>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="table" wire:loading.class="opacity-60">
            <thead>
                <tr>
                    @unless ($resourceModel->readOnly())
                        <th scope="col" class="w-10">
                            <input type="checkbox" class="checkbox" aria-label="{{ __('Select all on this page') }}"
                                   x-data
                                   @change="$wire.set('selected', $event.target.checked ? @js($items->getCollection()->map->getKey()->values()) : [])">
                        </th>
                    @endunless
                    @foreach ($columns as $field)
                        <th scope="col" aria-sort="{{ $currentSort === $field ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <button type="button" wire:click="sortBy('{{ $field }}')" class="inline-flex items-center gap-1 hover:text-zinc-900 dark:hover:text-zinc-100">
                                {{ \Illuminate\Support\Str::headline($field) }}
                                @if ($currentSort === $field)
                                    <x-crom::icon :name="$currentDirection === 'asc' ? 'chevron-up' : 'chevron-down'" class="h-3.5 w-3.5" />
                                @endif
                            </button>
                        </th>
                    @endforeach
                    <th scope="col" class="w-10"><span class="sr-only">{{ $resourceModel->readOnly() ? __('View') : __('Edit') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr wire:key="resource-{{ $item->getKey() }}">
                        @unless ($resourceModel->readOnly())
                            <td>
                                <input type="checkbox" class="checkbox" wire:model.live="selected" value="{{ $item->getKey() }}" aria-label="{{ __('Select') }}">
                            </td>
                        @endunless
                        @foreach ($columns as $field)
                            <td>
                                @if ($loop->first)
                                    <a href="{{ route('crom.resources.edit', [$resourceModel->handle(), $item->getKey()]) }}" class="font-medium hover:text-accent-700">
                                        {{ data_get($item, $field) }}
                                    </a>
                                @else
                                    {{ is_bool(data_get($item, $field)) ? (data_get($item, $field) ? __('Yes') : __('No')) : data_get($item, $field) }}
                                @endif
                            </td>
                        @endforeach
                        <td>
                            <a href="{{ route('crom.resources.edit', [$resourceModel->handle(), $item->getKey()]) }}" class="icon-btn" aria-label="{{ $resourceModel->readOnly() ? __('View') : __('Edit') }}">
                                <x-crom::icon :name="$resourceModel->readOnly() ? 'eye' : 'pencil'" class="h-4 w-4" />
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + ($resourceModel->readOnly() ? 1 : 2) }}" class="px-5 py-8 text-center text-sm text-zinc-500">{{ __('No items yet.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($items->hasPages())
        <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">{{ $items->links() }}</div>
    @endif
</div>
