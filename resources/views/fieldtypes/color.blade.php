<div class="flex flex-wrap items-center gap-2" x-data="{ value: $wire.$get(@js($model)) || '' }">
    <input type="color" class="h-10 w-12 cursor-pointer rounded border border-zinc-200 bg-white p-1"
           :value="value && value.startsWith('#') ? value : '#000000'"
           @input="value = $event.target.value; $wire.set(@js($model), value)"
           aria-label="{{ __('Colour picker') }}">
    <input id="{{ $id }}" type="text" x-model="value" @change="$wire.set(@js($model), value)" placeholder="#000000"
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($hasError) aria-invalid="true" @endif
           @class(['input max-w-[10rem] font-mono', 'input-error' => $hasError])>
    @foreach ((array) $fieldtype->config('swatches', []) as $swatch)
        @if (is_string($swatch) && $swatch !== '')
            <button type="button" class="h-8 w-8 rounded-md ring-1 ring-zinc-200" style="background: {{ $swatch }}"
                    @click="value = @js($swatch); $wire.set(@js($model), value)"
                    aria-label="{{ __('Use :color', ['color' => $swatch]) }}"></button>
        @endif
    @endforeach
</div>
