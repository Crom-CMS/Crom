<div class="space-y-2" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <input id="{{ $id }}" type="text" wire:model="{{ $model }}.url" placeholder="https://…"
           @if ($hasError) aria-invalid="true" @endif
           @class(['input', 'input-error' => $hasError])>
    @if ($fieldtype->config('with_text', true) !== false)
        <input type="text" wire:model="{{ $model }}.text" placeholder="{{ __('Link text') }}" class="input" aria-label="{{ __('Link text') }}">
    @endif
    <label class="flex items-center gap-2 text-sm text-zinc-600">
        <input type="checkbox" class="checkbox" wire:model="{{ $model }}.new_window">
        {{ __('Open in a new tab') }}
    </label>
</div>
