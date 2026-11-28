<div wire:ignore
     x-data="cromAssetsField({ model: @js($model), initial: @js($meta), max: @js($fieldtype->maxFiles()) })"
     @crom-assets-picked="pick($event.detail.assets)"
     @keydown.escape="open = false">
    <ul class="mb-2 grid grid-cols-3 gap-3 sm:grid-cols-4" x-show="items.length" aria-label="{{ __('Selected files') }}">
        <template x-for="(item, index) in items" :key="item.path">
            <li class="group relative overflow-hidden rounded-md bg-zinc-100 ring-1 ring-zinc-200">
                <template x-if="item.is_image"><img :src="item.url" alt="" class="aspect-square w-full object-cover"></template>
                <template x-if="!item.is_image">
                    <div class="grid aspect-square place-items-center text-zinc-400"><x-crom::icon name="document" class="h-8 w-8" /></div>
                </template>
                <div class="truncate bg-white px-2 py-1 text-xs" x-text="item.filename"></div>
                <button type="button" @click="remove(index)" class="absolute right-1 top-1 grid h-6 w-6 place-items-center rounded-full bg-white/90 text-zinc-700 shadow ring-1 ring-zinc-200 hover:text-red-600"
                        :aria-label="@js(__('Remove')) + ' ' + item.filename"><x-crom::icon name="x" class="h-3.5 w-3.5" /></button>
            </li>
        </template>
    </ul>

    <button id="{{ $id }}" type="button" class="btn btn-secondary btn-sm" x-show="canAdd" @click="open = true">
        <x-crom::icon name="image" class="h-4 w-4" /> {{ __('Choose file') }}
    </button>

    <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-dialog">
        <div class="flex max-h-[90vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl" @click.outside="open = false">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-3">
                <h2 id="{{ $id }}-dialog" class="font-semibold">{{ __('Choose a file') }}</h2>
                <button type="button" class="icon-btn" @click="open = false" aria-label="{{ __('Close') }}"><x-crom::icon name="x" /></button>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto p-5">
                <template x-if="open">
                    <div>
                        @include('crom::cp.partials.asset-browser', ['mode' => 'pick', 'folder' => (string) $fieldtype->config('folder', ''), 'max' => $fieldtype->maxFiles()])
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
