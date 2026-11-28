<div wire:ignore
     x-data="cromRichText({ model: @js($model), initial: @js(data_get($this->values ?? [], preg_replace('/^values\./', '', $model), '')), buttons: @js($fieldtype->buttons()) })"
     class="overflow-hidden rounded-md ring-1 ring-zinc-200 {{ $hasError ? 'ring-red-300' : '' }}">
    <div class="flex flex-wrap gap-0.5 border-b border-zinc-200 bg-zinc-50 px-1 py-1" role="toolbar" aria-label="{{ __('Formatting') }}">
        <template x-for="btn in buttons" :key="btn">
            <button type="button" class="icon-btn rounded px-2 py-1 text-xs font-medium" @mousedown.prevent="command(btn)" :aria-label="btn" x-text="label(btn)"></button>
        </template>
    </div>
    <div id="{{ $id }}" x-ref="editor" contenteditable="true"
         class="prose prose-sm max-w-none min-h-[8rem] px-3 py-2 focus:outline-none"
         @input="sync()" @blur="sync()"
         @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
         role="textbox" aria-multiline="true"></div>
</div>
