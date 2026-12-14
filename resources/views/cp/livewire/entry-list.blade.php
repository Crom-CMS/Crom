@php
    $labels = [
        'title' => __('Title'),
        'status' => __('Status'),
        'slug' => __('Slug'),
        'date' => __('Date'),
        'updated_at' => __('Updated'),
        'url' => __('URL'),
    ];
    $columns = array_values(array_filter($visibleColumns, fn ($c) => isset($labels[$c])));
@endphp
<div class="card">
    <div class="flex flex-wrap items-center gap-3 border-b border-zinc-200 p-4 dark:border-zinc-800">
        <div class="relative min-w-[12rem] flex-1">
            <label for="entry-search" class="sr-only">{{ __('Search') }}</label>
            <x-crom::icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" />
            <input id="entry-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search by title…') }}" class="input pl-9">
        </div>
        <label for="entry-status" class="sr-only">{{ __('Status') }}</label>
        <select id="entry-status" wire:model.live="status" class="input w-auto">
            <option value="">{{ __('All statuses') }}</option>
            <option value="published">{{ __('Published') }}</option>
            <option value="draft">{{ __('Draft') }}</option>
        </select>

        <div x-data="{ open: false }" class="relative" @click.outside="open = false">
            <button type="button" class="btn btn-secondary btn-sm" @click="open = !open" :aria-expanded="open">{{ __('Columns') }}</button>
            <div x-cloak x-show="open" class="absolute right-0 z-10 mt-1 w-48 rounded-lg bg-white p-2 shadow-lg ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                @foreach ($allColumns as $column)
                    <label class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <input type="checkbox" class="checkbox" @checked(in_array($column, $visibleColumns, true))
                               @disabled($column === 'title')
                               wire:click.prevent="toggleColumn('{{ $column }}')">
                        {{ $labels[$column] }}
                    </label>
                @endforeach
            </div>
        </div>
    </div>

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

    @if (count($selected))
        <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 bg-accent-50 px-4 py-2 text-sm dark:border-zinc-800 dark:bg-accent-950/40" role="region" aria-label="{{ __('Bulk actions') }}">
            <span class="font-medium text-accent-900 dark:text-accent-200">{{ trans_choice(':count selected|:count selected', count($selected), ['count' => count($selected)]) }}</span>
            <button type="button" wire:click="bulk('publish')" class="btn btn-secondary btn-sm">{{ __('Publish') }}</button>
            <button type="button" wire:click="bulk('unpublish')" class="btn btn-secondary btn-sm">{{ __('Unpublish') }}</button>
            <button type="button" wire:click="bulk('delete')" wire:confirm="{{ __('Delete the selected entries? This cannot be undone.') }}" class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">{{ __('Clear') }}</button>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="table" wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <th scope="col" class="w-10">
                        <input type="checkbox" class="checkbox" aria-label="{{ __('Select all on this page') }}"
                               x-data
                               @change="$wire.set('selected', $event.target.checked ? @js($entries->getCollection()->map->id()->values()) : [])">
                    </th>
                    @foreach ($columns as $field)
                        <th scope="col" @if(in_array($field, \Crom\Cp\Livewire\EntryList::SORTABLE, true)) aria-sort="{{ $currentSort === $field ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif>
                            @if (in_array($field, \Crom\Cp\Livewire\EntryList::SORTABLE, true))
                                <button type="button" wire:click="sortBy('{{ $field }}')" class="inline-flex items-center gap-1 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    {{ $labels[$field] }}
                                    @if ($currentSort === $field)
                                        <x-crom::icon :name="$currentDirection === 'asc' ? 'chevron-up' : 'chevron-down'" class="h-3.5 w-3.5" />
                                    @endif
                                </button>
                            @else
                                {{ $labels[$field] }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr wire:key="entry-{{ $entry->id() }}">
                        <td><input type="checkbox" class="checkbox" value="{{ $entry->id() }}" wire:model.live="selected" aria-label="{{ __('Select :title', ['title' => $entry->title()]) }}"></td>
                        @foreach ($columns as $field)
                            <td @class(['max-w-md' => $field === 'title', 'whitespace-nowrap text-zinc-600 dark:text-zinc-400' => in_array($field, ['slug', 'date', 'updated_at', 'url'], true)])>
                                @if ($field === 'title')
                                    @if ($thumbnails !== null)
                                        <div class="flex items-center gap-3">
                                            @php($thumbShape = $collectionModel->listingThumbnailShape() === 'circle' ? 'rounded-full' : 'rounded-md')
                                            @if (isset($thumbnails[$entry->id()]))
                                                <img src="{{ $thumbnails[$entry->id()] }}" alt="" width="32" height="32" loading="lazy" class="h-8 w-8 shrink-0 object-cover bg-zinc-100 dark:bg-zinc-800 {{ $thumbShape }}" data-crom-thumbnail>
                                            @else
                                                <span class="h-8 w-8 shrink-0 bg-zinc-100 dark:bg-zinc-800 {{ $thumbShape }}" aria-hidden="true"></span>
                                            @endif
                                            <div class="min-w-0">
                                    @endif
                                    <a href="{{ route('crom.entries.edit', [$collectionModel->handle(), $entry->id()]) }}" class="block truncate font-medium hover:text-accent-700">{{ $entry->title() }}</a>
                                    @if ($entry->uri() === '/')
                                        <span class="badge badge-published mt-1">{{ __('Homepage') }}</span>
                                    @endif
                                    @if ($entry->url() && ! in_array('url', $columns, true))
                                        <span class="block truncate font-mono text-xs text-zinc-400">{{ $entry->url() }}</span>
                                    @endif
                                    @if ($canSetHomepage && $entry->uri() !== '/')
                                        <button type="button" wire:click="setHomepage('{{ $entry->id() }}')" wire:confirm="{{ __('Set this page as the homepage? It will be served at /.') }}" class="mt-1 text-xs font-medium text-accent-700 hover:underline">{{ __('Set as homepage') }}</button>
                                    @endif
                                    @if ($thumbnails !== null)
                                            </div>
                                        </div>
                                    @endif
                                @elseif ($field === 'status')
                                    <x-crom::status :status="$entry->displayStatus()" />
                                @elseif ($field === 'slug')
                                    {{ $entry->slug() }}
                                @elseif ($field === 'date')
                                    {{ $entry->date()?->translatedFormat('j M Y') ?: '—' }}
                                @elseif ($field === 'updated_at')
                                    {{ $entry->updatedAt()?->diffForHumans() }}
                                @elseif ($field === 'url')
                                    <span class="font-mono text-xs">{{ $entry->url() ?: '—' }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + 1 }}" class="py-12 text-center text-zinc-500">
                            {{ $search !== '' || $status !== '' ? __('No entries match your filters.') : __('No entries yet.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($entries->lastPage() > 1)
        <nav class="flex items-center justify-between border-t border-zinc-200 px-4 py-3 text-sm dark:border-zinc-800" aria-label="{{ __('Entry pages') }}">
            <span class="text-zinc-500">{{ __('Page :current of :last · :total entries', ['current' => $entries->currentPage(), 'last' => $entries->lastPage(), 'total' => $entries->total()]) }}</span>
            <div class="flex gap-2">
                <button type="button" wire:click="previousPage" @disabled($entries->onFirstPage()) class="btn btn-secondary btn-sm">{{ __('Previous') }}</button>
                <button type="button" wire:click="nextPage" @disabled(! $entries->hasMorePages()) class="btn btn-secondary btn-sm">{{ __('Next') }}</button>
            </div>
        </nav>
    @endif
</div>
