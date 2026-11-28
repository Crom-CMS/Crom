<div class="space-y-1">
    @if ($fieldtype->config('mode'))
        <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">{{ $fieldtype->config('mode') }}</p>
    @endif
    <textarea id="{{ $id }}" wire:model="{{ $model }}" rows="{{ max(4, (int) $fieldtype->config('rows', 12)) }}"
              spellcheck="false"
              @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
              @if ($hasError) aria-invalid="true" @endif
              @class(['input font-mono text-sm leading-relaxed', 'input-error' => $hasError])></textarea>
</div>
