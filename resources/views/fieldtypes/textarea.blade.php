@php
    $limit = (int) ($fieldtype->config('character_limit') ?: $fieldtype->config('counter'));
@endphp
<textarea id="{{ $id }}" wire:model="{{ $model }}" rows="{{ (int) $fieldtype->config('rows', 4) }}"
          placeholder="{{ $fieldtype->config('placeholder') }}"
          @if ($fieldtype->config('character_limit')) maxlength="{{ (int) $fieldtype->config('character_limit') }}" @endif
          @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
          @if ($hasError) aria-invalid="true" @endif
          @class(['input', 'input-error' => $hasError])></textarea>
@if ($limit)
    <p class="help text-right tabular-nums" x-data
       :class="(String($wire.$get(@js($model)) ?? '')).length > {{ $limit }} ? 'text-amber-600' : ''">
        <span x-text="(String($wire.$get(@js($model)) ?? '')).length">0</span>/{{ $limit }}
    </p>
@endif
