<div x-data="cromTree(@js($tree), @js(route('crom.collections.tree', $collection->handle())))" class="card">
    <div class="flex items-center justify-between gap-4 border-b border-zinc-200 px-5 py-3">
        <p class="text-sm text-zinc-500">{{ __('Drag pages to reorder or nest them. You can also use the arrow buttons.') }}</p>
        <button type="button" class="btn btn-primary btn-sm" :disabled="!dirty || saving" @click="save()">
            <span x-show="!saving">{{ __('Save order') }}</span>
            <span x-cloak x-show="saving">{{ __('Saving…') }}</span>
        </button>
    </div>

    <template x-if="rows.length === 0">
        <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No pages yet.') }}</p>
    </template>

    <ul class="divide-y divide-zinc-100" role="tree" aria-label="{{ __('Pages') }}">
        <template x-for="row in rows" :key="row.node.id">
            <li role="treeitem" :aria-level="row.depth + 1"
                draggable="true"
                @dragstart="dragStart($event, row.node.id)"
                @dragend="dragEnd()"
                @dragover.prevent="dragOver($event, row.node.id)"
                @dragleave="dropTarget = null"
                @drop.prevent="drop()"
                class="group relative flex items-center gap-2 py-2 pr-4 transition"
                :class="{
                    'opacity-40': dragging === row.node.id,
                    'bg-accent-50': dropTarget?.id === row.node.id && dropTarget.zone === 'inside',
                }"
                :style="`padding-left: ${1 + row.depth * 1.75}rem`">
                <span x-show="dropTarget?.id === row.node.id && dropTarget.zone === 'before'" class="absolute inset-x-4 top-0 h-0.5 bg-accent-500"></span>
                <span x-show="dropTarget?.id === row.node.id && dropTarget.zone === 'after'" class="absolute inset-x-4 bottom-0 h-0.5 bg-accent-500"></span>

                <span class="cursor-grab text-zinc-300 group-hover:text-zinc-500" aria-hidden="true"><x-crom::icon name="grip" class="h-5 w-5" /></span>
                <span x-show="row.node.home" class="text-accent-700" title="{{ __('Homepage') }}"><x-crom::icon name="home" class="h-4 w-4" /><span class="sr-only">{{ __('Homepage') }}</span></span>
                <a :href="row.node.edit_url" class="min-w-0 flex-1 truncate text-sm font-medium hover:text-accent-700" x-text="row.node.title"></a>
                <span class="hidden font-mono text-xs text-zinc-400 md:inline" x-text="row.node.url"></span>
                <span class="badge" :class="row.node.status === 'published' ? 'badge-published' : 'badge-draft'"
                      x-text="row.node.status === 'published' ? @js(__('Published')) : @js(__('Draft'))"></span>

                <span class="flex items-center opacity-60 group-hover:opacity-100 group-focus-within:opacity-100">
                    <button type="button" class="icon-btn" @click="moveUp(row.node.id)" :aria-label="@js(__('Move up')) + ' ' + row.node.title"><x-crom::icon name="chevron-up" class="h-4 w-4" /></button>
                    <button type="button" class="icon-btn" @click="moveDown(row.node.id)" :aria-label="@js(__('Move down')) + ' ' + row.node.title"><x-crom::icon name="chevron-down" class="h-4 w-4" /></button>
                    <button type="button" class="icon-btn" @click="outdent(row.node.id)" :aria-label="@js(__('Move out')) + ' ' + row.node.title"><x-crom::icon name="chevron-left" class="h-4 w-4" /></button>
                    <button type="button" class="icon-btn" @click="indent(row.node.id)" :aria-label="@js(__('Nest under previous')) + ' ' + row.node.title"><x-crom::icon name="chevron-right" class="h-4 w-4" /></button>
                    <a :href="@js(route('crom.entries.create', $collection->handle())) + '?parent=' + row.node.id" class="icon-btn" :aria-label="@js(__('Add child page to')) + ' ' + row.node.title"><x-crom::icon name="plus" class="h-4 w-4" /></a>
                    @if ($canSetHomepage)
                        <form method="POST" action="{{ route('crom.collections.home', $collection->handle()) }}" class="inline" x-show="!row.node.home"
                              @submit="if (! confirm(@js(__('Set this page as the homepage? It will be served at /.')))) $event.preventDefault()">
                            @csrf
                            <input type="hidden" name="entry" :value="row.node.id">
                            <button type="submit" class="icon-btn" title="{{ __('Set as homepage') }}" :aria-label="@js(__('Set as homepage'))"><x-crom::icon name="home" class="h-4 w-4" /></button>
                        </form>
                    @endif
                </span>
            </li>
        </template>
    </ul>
</div>
