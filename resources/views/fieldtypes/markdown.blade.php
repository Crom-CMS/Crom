<div x-data="cromMarkdown(@js($model))"
     @class(['overflow-hidden rounded-md bg-white shadow-sm ring-1 focus-within:ring-2 focus-within:ring-accent-600', 'ring-red-400' => $hasError, 'ring-zinc-300' => ! $hasError])>
    <div class="flex items-center gap-1 border-b border-zinc-200 bg-zinc-50 px-2 py-1" role="tablist" aria-label="{{ __('Editor mode') }}">
        <button type="button" role="tab" class="seg" :class="mode === 'write' && 'seg-active'" :aria-selected="mode === 'write'" @click="mode = 'write'">{{ __('Write') }}</button>
        <button type="button" role="tab" class="seg" :class="mode === 'preview' && 'seg-active'" :aria-selected="mode === 'preview'" @click="preview()">{{ __('Preview') }}</button>
        <span class="ml-auto text-xs text-zinc-400">Markdown</span>
    </div>
    <textarea id="{{ $id }}" x-show="mode === 'write'" wire:model="{{ $model }}" rows="{{ (int) $fieldtype->config('rows', 12) }}"
              @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
              class="block w-full resize-y border-0 px-3 py-2 font-mono text-sm leading-relaxed text-zinc-900 focus:ring-0"></textarea>
    <div x-cloak x-show="mode === 'preview'" class="crom-prose min-h-[10rem] px-4 py-3" x-html="html" aria-live="polite"></div>
</div>
