@php
    $min = (float) ($fieldtype->config('min') ?? 0);
    $max = (float) ($fieldtype->config('max') ?? 100);
    $step = (float) ($fieldtype->config('step') ?? 1);
@endphp
<div class="flex items-center gap-3" x-data="{ value: $wire.$get(@js($model)) ?? {{ $min }} }">
    <input id="{{ $id }}" type="range" x-model.number="value" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}"
           @input="$wire.set(@js($model), value)"
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($hasError) aria-invalid="true" @endif
           class="w-full accent-[var(--color-accent-600,#4f46e5)]">
    <output class="w-12 shrink-0 text-right text-sm tabular-nums text-zinc-600" x-text="value"></output>
</div>
