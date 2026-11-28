<div x-data="cromSlug(@js($model), @js('values.'.$fieldtype->from()))">
    <input id="{{ $id }}" type="text" wire:model="{{ $model }}" @input="auto = false" spellcheck="false" autocapitalize="off"
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($hasError) aria-invalid="true" @endif
           @class(['input font-mono', 'input-error' => $hasError])>
</div>
