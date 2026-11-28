<div wire:ignore
     x-data="cromListField({ model: @js($model), initial: @js($meta['items'] ?? data_get($this->values ?? [], preg_replace('/^values\./', '', $model), [])), max: @js($fieldtype->config('max_items')) })">
    <ul class="mb-2 space-y-1" x-show="items.length" aria-label="{{ __('List items') }}">
        <template x-for="(item, index) in items" :key="index">
            <li class="flex items-center gap-2">
                <input type="text" class="input" x-model="items[index]" @change="sync()" :aria-label="@js(__('Item')) + ' ' + (index + 1)">
                <button type="button" class="icon-btn hover:text-red-600" @click="remove(index)" :aria-label="@js(__('Remove'))"><x-crom::icon name="x" class="h-4 w-4" /></button>
            </li>
        </template>
    </ul>
    <button type="button" class="btn btn-ghost btn-sm" x-show="canAdd" @click="add()">
        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add item') }}
    </button>
</div>
