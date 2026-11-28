<div wire:ignore
     x-data="cromArrayField({ model: @js($model), initial: @js($meta['rows'] ?? []), keyed: @js($fieldtype->config('value_mode') !== 'single') })">
    <div class="space-y-2">
        <template x-for="(row, index) in rows" :key="index">
            <div class="flex items-center gap-2">
                <input type="text" class="input font-mono" x-model="row.key" @change="sync()" placeholder="{{ __('key') }}" :aria-label="@js(__('Key'))">
                <input type="text" class="input" x-show="keyed" x-model="row.value" @change="sync()" placeholder="{{ __('value') }}" :aria-label="@js(__('Value'))">
                <button type="button" class="icon-btn hover:text-red-600" @click="remove(index)" :aria-label="@js(__('Remove'))"><x-crom::icon name="x" class="h-4 w-4" /></button>
            </div>
        </template>
    </div>
    <button type="button" class="btn btn-ghost btn-sm mt-2" @click="add()">
        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add pair') }}
    </button>
</div>
