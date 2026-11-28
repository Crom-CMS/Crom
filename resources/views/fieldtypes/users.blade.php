<div wire:ignore
     x-data="cromUsersField({
        model: @js($model),
        initial: @js($meta['selected'] ?? []),
        options: @js($meta['options'] ?? []),
        max: @js($fieldtype->maxItems()),
     })"
     @click.outside="open = false">
    <ul class="mb-2 space-y-1" x-show="items.length" aria-label="{{ __('Selected users') }}">
        <template x-for="(item, index) in items" :key="item.id">
            <li class="flex items-center gap-2 rounded-md bg-white px-3 py-2 text-sm ring-1 ring-zinc-200">
                <span class="min-w-0 flex-1 truncate" x-text="item.name"></span>
                <span class="text-xs text-zinc-400" x-text="item.email"></span>
                <button type="button" class="icon-btn" @click="remove(index)" :aria-label="@js(__('Remove')) + ' ' + item.name"><x-crom::icon name="x" class="h-4 w-4" /></button>
            </li>
        </template>
    </ul>

    <div class="relative" x-show="canAdd">
        <input id="{{ $id }}" type="text" x-model="query" @focus="open = true" @input="open = true"
               @keydown.arrow-down.prevent="highlight(1)" @keydown.arrow-up.prevent="highlight(-1)"
               @keydown.enter.prevent="choose(matches[active])" @keydown.escape="open = false"
               role="combobox" :aria-expanded="open" aria-controls="{{ $id }}-listbox" aria-autocomplete="list"
               placeholder="{{ __('Search users…') }}" class="input" autocomplete="off">
        <ul id="{{ $id }}-listbox" role="listbox" x-cloak x-show="open"
            class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md bg-white py-1 shadow-lg ring-1 ring-zinc-200">
            <template x-for="(result, index) in matches" :key="result.id">
                <li role="option" :aria-selected="index === active" @mousedown.prevent="choose(result)" @mouseenter="active = index"
                    class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm" :class="index === active ? 'bg-accent-50 text-accent-900' : ''">
                    <span class="min-w-0 flex-1 truncate" x-text="result.name"></span>
                    <span class="text-xs text-zinc-400" x-text="result.email"></span>
                </li>
            </template>
            <li x-show="matches.length === 0" class="px-3 py-2 text-sm text-zinc-500">{{ __('No matching users.') }}</li>
        </ul>
    </div>
</div>
