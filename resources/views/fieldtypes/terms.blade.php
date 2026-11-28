<div wire:ignore class="relative"
     x-data="cromTermsField({
        model: @js($model),
        selected: @js($meta['selected'] ?? []),
        options: @js($meta['options'] ?? []),
        max: @js($fieldtype->maxItems()),
        create: @js($fieldtype->canCreate()),
     })"
     @click.outside="open = false">
    <div class="input flex min-h-[2.5rem] flex-wrap items-center gap-1.5 py-1.5" @click="$refs.input.focus()">
        <template x-for="(item, index) in items" :key="item.value">
            <span class="inline-flex items-center gap-1 rounded-md bg-accent-50 px-2 py-0.5 text-sm text-accent-800 ring-1 ring-accent-200">
                <span x-text="item.label"></span>
                <button type="button" class="text-accent-500 hover:text-accent-800" @click.stop="remove(index)" :aria-label="@js(__('Remove')) + ' ' + item.label">&times;</button>
            </span>
        </template>
        <input id="{{ $id }}" x-ref="input" type="text" x-model="query" x-show="canAdd"
               @focus="open = true" @input="open = true; active = 0"
               @keydown.arrow-down.prevent="highlight(1)" @keydown.arrow-up.prevent="highlight(-1)"
               @keydown.enter.prevent="choose()" @keydown.comma.prevent="choose()" @keydown.escape="open = false"
               @keydown.backspace="query === '' && items.length && remove(items.length - 1)"
               role="combobox" :aria-expanded="open" aria-controls="{{ $id }}-listbox" aria-autocomplete="list"
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               placeholder="{{ $fieldtype->canCreate() ? __('Add or create terms…') : __('Add terms…') }}"
               class="min-w-[8rem] flex-1 border-0 bg-transparent p-0 text-sm focus:outline-none focus:ring-0" autocomplete="off">
    </div>
    <ul id="{{ $id }}-listbox" role="listbox" x-cloak x-show="open && (matches.length || creatable)"
        class="absolute z-20 mt-1 max-h-64 w-full max-w-md overflow-y-auto rounded-md bg-white py-1 shadow-lg ring-1 ring-zinc-200">
        <template x-for="(option, index) in matches" :key="option.value">
            <li role="option" :aria-selected="index === active" @mousedown.prevent="choose(option)" @mouseenter="active = index"
                class="cursor-pointer px-3 py-2 text-sm" :class="index === active ? 'bg-accent-50 text-accent-900' : ''" x-text="option.label"></li>
        </template>
        <li x-show="creatable" role="option" @mousedown.prevent="choose({ value: query.trim(), label: query.trim() })"
            class="cursor-pointer px-3 py-2 text-sm text-zinc-600 hover:bg-zinc-50">
            {{ __('Create') }} “<span x-text="query.trim()"></span>”
        </li>
    </ul>
</div>
