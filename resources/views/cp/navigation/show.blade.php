<x-crom::layout :title="$menu->title()">
    <div x-data="cromMenuEditor(@js([
            'menu' => $state,
            'saveUrl' => route('crom.navigation.update', $menu->handle()),
            'searchUrl' => route('crom.entries.search'),
            'terms' => $terms,
            'text' => [
                'untitled' => __('Untitled'),
                'noLink' => __('No link'),
                'missing' => __('Missing: removed or deleted'),
                'chooseEntry' => __('Choose an entry.'),
                'chooseTerm' => __('Choose a term.'),
                'enterUrl' => __('Enter a URL.'),
                'enterTitle' => __('A text item needs a title.'),
                'confirmRemove' => __('Remove this item and the items nested under it?'),
            ],
        ]))" @keydown.window.prevent.ctrl.s="save()" @keydown.window.prevent.meta.s="save()">

        <x-crom::page-header :title="$menu->title()" :back="['url' => route('crom.navigation.index'), 'label' => __('Navigation')]">
            <x-slot:actions>
                <span x-show="dirty" x-cloak class="text-xs text-zinc-500">{{ __('Unsaved changes') }}</span>
                <button type="button" class="btn btn-primary" @click="save()" :disabled="saving">
                    <span x-text="saving ? @js(__('Saving…')) : @js(__('Save menu'))"></span>
                </button>
            </x-slot:actions>
        </x-crom::page-header>

        <div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
            <div class="card">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 px-5 py-3">
                    <p class="text-sm text-zinc-500">{{ __('Drag items to reorder or nest them, or use the arrow buttons.') }}</p>
                    <button type="button" class="btn btn-secondary btn-sm" @click="openAdd()"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add item') }}</button>
                </div>

                <template x-if="rows.length === 0">
                    <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('This menu is empty. Add links to entries, terms or any URL.') }}</p>
                </template>

                <ul class="divide-y divide-zinc-100" role="tree" aria-label="{{ __('Menu items') }}">
                    <template x-for="row in rows" :key="row.node.id">
                        <li role="treeitem" :aria-level="row.depth + 1"
                            draggable="true"
                            @dragstart="dragStart($event, row.node.id)"
                            @dragend="dragEnd()"
                            @dragover.prevent="dragOver($event, row.node.id)"
                            @dragleave="dropTarget = null"
                            @drop.prevent="drop()"
                            class="group relative py-2 pr-4 transition"
                            :class="{
                                'opacity-40': dragging === row.node.id,
                                'bg-accent-50': dropTarget?.id === row.node.id && dropTarget.zone === 'inside',
                                'bg-red-50': rowError(row.path),
                            }"
                            :style="`padding-left: ${1 + row.depth * 1.75}rem`">
                            <span x-show="dropTarget?.id === row.node.id && dropTarget.zone === 'before'" class="absolute inset-x-4 top-0 h-0.5 bg-accent-500"></span>
                            <span x-show="dropTarget?.id === row.node.id && dropTarget.zone === 'after'" class="absolute inset-x-4 bottom-0 h-0.5 bg-accent-500"></span>

                            <div class="flex items-center gap-2">
                                <span class="cursor-grab text-zinc-300 group-hover:text-zinc-500" aria-hidden="true"><x-crom::icon name="grip" class="h-5 w-5" /></span>
                                <button type="button" class="min-w-0 flex-1 truncate text-left text-sm font-medium hover:text-accent-700" @click="openEdit(row.node.id)" x-text="label(row.node)"></button>
                                <span class="hidden truncate font-mono text-xs md:inline" :class="['entry', 'term'].includes(row.node.type) && !row.node.target ? 'text-red-600' : 'text-zinc-400'" x-text="hint(row.node)"></span>
                                <span class="badge badge-draft" x-show="row.node.target?.status === 'draft'" x-cloak>{{ __('Draft') }}</span>
                                <span class="badge" x-text="{ entry: @js(__('Entry')), term: @js(__('Term')), url: @js(__('URL')), text: @js(__('Text')) }[row.node.type]"></span>

                                <span class="flex items-center opacity-60 group-hover:opacity-100 group-focus-within:opacity-100">
                                    <button type="button" class="icon-btn" @click="moveUp(row.node.id)" :aria-label="@js(__('Move up')) + ' ' + label(row.node)"><x-crom::icon name="chevron-up" class="h-4 w-4" /></button>
                                    <button type="button" class="icon-btn" @click="moveDown(row.node.id)" :aria-label="@js(__('Move down')) + ' ' + label(row.node)"><x-crom::icon name="chevron-down" class="h-4 w-4" /></button>
                                    <button type="button" class="icon-btn" @click="outdent(row.node.id)" :aria-label="@js(__('Move out')) + ' ' + label(row.node)"><x-crom::icon name="chevron-left" class="h-4 w-4" /></button>
                                    <button type="button" class="icon-btn" @click="indent(row.node.id)" :aria-label="@js(__('Nest under previous')) + ' ' + label(row.node)"><x-crom::icon name="chevron-right" class="h-4 w-4" /></button>
                                    <button type="button" class="icon-btn" @click="openAdd(row.node.id)" :aria-label="@js(__('Add item under')) + ' ' + label(row.node)"><x-crom::icon name="plus" class="h-4 w-4" /></button>
                                    <button type="button" class="icon-btn hover:text-red-600" @click="remove(row.node.id)" :aria-label="@js(__('Remove')) + ' ' + label(row.node)"><x-crom::icon name="trash" class="h-4 w-4" /></button>
                                </span>
                            </div>
                            <p class="error mt-1 pl-7" x-show="rowError(row.path)" x-text="rowError(row.path)"></p>
                        </li>
                    </template>
                </ul>
            </div>

            <div class="space-y-6">
                <div class="card space-y-4 p-5">
                    <div>
                        <label for="menu-title" class="label">{{ __('Title') }}</label>
                        <input id="menu-title" type="text" class="input mt-1" :class="errors.title && 'input-error'" x-model="title" maxlength="100">
                        <p class="error mt-1" x-show="errors.title" x-text="errors.title?.[0]"></p>
                    </div>
                    <div>
                        <label for="menu-depth" class="label">{{ __('Maximum depth') }}</label>
                        <input id="menu-depth" type="number" min="1" max="{{ \Crom\Cp\Controllers\NavigationController::MAX_DEPTH }}" class="input mt-1" :class="errors.max_depth && 'input-error'" x-model="maxDepth" placeholder="{{ __('No limit') }}" aria-describedby="menu-depth-help">
                        <p id="menu-depth-help" class="help mt-1">{{ __('Deeper items are not shown on the site.') }}</p>
                        <p class="error mt-1" x-show="errors.max_depth" x-text="errors.max_depth?.[0]"></p>
                    </div>
                </div>

                <div class="card p-5 text-sm text-zinc-600">
                    <p class="font-medium text-zinc-900">{{ __('In templates') }}</p>
                    @php
                        [$open, $close] = [str_repeat('{', 2), str_repeat('}', 2)];
                    @endphp
                    <pre class="mt-2 overflow-x-auto rounded-md bg-zinc-50 p-3 font-mono text-xs">{{ "{$open} nav:{$menu->handle()} {$close}\n  <a href=\"{$open} url {$close}\">{$open} title {$close}</a>\n{$open} /nav:{$menu->handle()} {$close}" }}</pre>
                    <p class="mt-2">{{ __('In Blade:') }} <code class="font-mono text-xs">crom_nav('{{ $menu->handle() }}')</code></p>
                </div>

                <form method="POST" action="{{ route('crom.navigation.destroy', $menu->handle()) }}"
                      x-data @submit="if (! confirm(@js(__('Delete this menu? Templates using it fall back to the collection with the same handle, if any.')))) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete menu') }}</button>
                </form>
            </div>
        </div>

        <div x-cloak x-show="form" x-transition.opacity class="fixed inset-0 z-40 grid place-items-center bg-zinc-900/40 p-4" @keydown.escape.window="form = null">
            <template x-if="form">
                <form class="card flex max-h-[85vh] w-full max-w-xl flex-col" @click.outside="form = null" @submit.prevent="applyForm()" role="dialog" aria-modal="true" aria-labelledby="item-form-title">
                    <div class="flex items-center gap-3 border-b border-zinc-100 px-5 py-3">
                        <h2 id="item-form-title" class="flex-1 text-sm font-semibold" x-text="form.mode === 'edit' ? @js(__('Edit item')) : @js(__('Add item'))"></h2>
                        <button type="button" class="icon-btn" @click="form = null" aria-label="{{ __('Close') }}"><x-crom::icon name="x" class="h-4 w-4" /></button>
                    </div>

                    <div class="space-y-4 overflow-y-auto p-5">
                        <div class="flex flex-wrap gap-1 rounded-lg bg-zinc-100 p-1" role="radiogroup" aria-label="{{ __('Links to') }}">
                            @foreach (['entry' => __('Entry'), 'term' => __('Term'), 'url' => __('URL'), 'text' => __('Text only')] as $type => $typeLabel)
                                <button type="button" role="radio" class="flex-1 rounded-md px-3 py-1.5 text-sm font-medium transition"
                                        :class="form.type === @js($type) ? 'bg-white text-zinc-900 shadow-sm' : 'text-zinc-600 hover:text-zinc-900'"
                                        :aria-checked="form.type === @js($type)" @click="setType(@js($type))">{{ $typeLabel }}</button>
                            @endforeach
                        </div>

                        <template x-if="form.type === 'entry' || form.type === 'term'">
                            <div>
                                <div x-show="form.target" class="mb-2 flex items-center gap-2 rounded-md bg-accent-50 px-3 py-2 text-sm">
                                    <x-crom::icon name="check" class="h-4 w-4 text-accent-700" />
                                    <span class="flex-1 truncate font-medium" x-text="form.target?.label"></span>
                                    <span class="truncate text-xs text-zinc-500" x-text="form.target?.hint"></span>
                                </div>
                                <label for="item-query" class="label" x-text="form.type === 'entry' ? @js(__('Find an entry')) : @js(__('Find a term'))"></label>
                                <input id="item-query" x-ref="formQuery" type="search" class="input mt-1" x-model="form.query" @input.debounce.250ms="search()" @keydown.enter.prevent autocomplete="off">
                                <ul class="mt-2 max-h-56 divide-y divide-zinc-100 overflow-y-auto rounded-md ring-1 ring-zinc-200">
                                    <template x-for="result in (form.type === 'entry' ? form.results : termMatches)" :key="result.id ?? result.value">
                                        <li>
                                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-zinc-50"
                                                    :class="(form.type === 'entry' ? form.entry === result.id : form.term === result.value) && 'bg-accent-50'"
                                                    @click="form.type === 'entry' ? pickEntry(result) : pickTerm(result)">
                                                <span class="flex-1 truncate" x-text="result.title ?? result.label"></span>
                                                <span class="badge badge-draft" x-show="result.status === 'draft'">{{ __('Draft') }}</span>
                                                <span class="text-xs text-zinc-500" x-text="result.collection ?? result.group"></span>
                                            </button>
                                        </li>
                                    </template>
                                    <li x-show="(form.type === 'entry' ? form.results : termMatches).length === 0" class="px-3 py-3 text-sm text-zinc-500">{{ __('Nothing found.') }}</li>
                                </ul>
                            </div>
                        </template>

                        <template x-if="form.type === 'url'">
                            <div>
                                <label for="item-url" class="label">{{ __('URL') }}</label>
                                <input id="item-url" type="text" class="input mt-1 font-mono" x-model="form.url" placeholder="https://example.com" aria-describedby="item-url-help">
                                <p id="item-url-help" class="help mt-1">{{ __('A path like /contact, an anchor like #top, or a full URL (https://, mailto:, tel:).') }}</p>
                            </div>
                        </template>

                        <div>
                            <label for="item-title" class="label">{{ __('Title') }}</label>
                            <input id="item-title" type="text" class="input mt-1" x-model="form.title" maxlength="200"
                                   :placeholder="form.target?.label ?? ''" aria-describedby="item-title-help">
                            <p id="item-title-help" class="help mt-1" x-text="['entry', 'term'].includes(form.type) ? @js(__('Leave empty to use the entry or term title.')) : (form.type === 'text' ? @js(__('Shown as a heading without a link, e.g. to group items.')) : '')"></p>
                        </div>

                        <label x-show="form.type !== 'text'" class="flex items-center gap-3 text-sm">
                            <input type="checkbox" class="peer sr-only" x-model="form.new_window">
                            <span class="toggle"></span>
                            <span>{{ __('Open in a new tab') }}</span>
                        </label>

                        <p class="error" x-show="form.error" x-text="form.error"></p>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-zinc-100 px-5 py-3">
                        <button type="button" class="btn btn-ghost" @click="form = null">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-primary" x-text="form.mode === 'edit' ? @js(__('Apply')) : @js(__('Add item'))"></button>
                    </div>
                </form>
            </template>
        </div>
    </div>
</x-crom::layout>
