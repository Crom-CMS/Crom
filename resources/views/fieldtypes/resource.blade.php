@php
    $meta = $meta ?? [];
@endphp
<div wire:ignore
     x-data="cromResourceField({
        model: @js($model),
        initial: @js($meta['selected'] ?? []),
        max: @js($fieldtype->maxItems()),
        searchUrl: @js($meta['searchUrl'] ?? null),
     })"
     @click.outside="open = false">
    <ul class="mb-2 space-y-1" x-show="items.length" aria-label="{{ __('Selected') }}">
        <template x-for="(item, index) in items" :key="item.id">
            <li class="flex items-center gap-2 rounded-md bg-white px-3 py-2 text-sm ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                <span class="min-w-0 flex-1 truncate" x-text="item.title"></span>
                <button type="button" class="icon-btn" @click="move(index, -1)" x-show="items.length > 1" :aria-label="@js(__('Move up')) + ' ' + item.title"><x-crom::icon name="chevron-up" class="h-4 w-4" /></button>
                <button type="button" class="icon-btn" @click="remove(index)" :aria-label="@js(__('Remove')) + ' ' + item.title"><x-crom::icon name="x" class="h-4 w-4" /></button>
            </li>
        </template>
    </ul>

    <div class="relative" x-show="canAdd">
        <input id="{{ $id }}" type="text" x-model="query" @input.debounce.250ms="search()" @focus="search()"
               @keydown.arrow-down.prevent="highlight(1)" @keydown.arrow-up.prevent="highlight(-1)"
               @keydown.enter.prevent="choose(results[active])" @keydown.escape="open = false"
               role="combobox" :aria-expanded="open" aria-controls="{{ $id }}-listbox" aria-autocomplete="list"
               placeholder="{{ __('Search…') }}" class="input" autocomplete="off" :disabled="!searchUrl">
        <ul id="{{ $id }}-listbox" role="listbox" x-cloak x-show="open"
            class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md bg-white py-1 shadow-lg ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
            <template x-for="(result, index) in results" :key="result.id">
                <li role="option" :aria-selected="index === active" @mousedown.prevent="choose(result)" @mouseenter="active = index"
                    class="cursor-pointer px-3 py-2 text-sm" :class="index === active ? 'bg-accent-50 text-accent-900 dark:bg-accent-950 dark:text-accent-100' : ''">
                    <span class="truncate" x-text="result.title"></span>
                </li>
            </template>
            <li x-show="results.length === 0" class="px-3 py-2 text-sm text-zinc-500">{{ __('No matches.') }}</li>
        </ul>
    </div>
</div>
