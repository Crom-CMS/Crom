<div id="{{ $id }}" role="radiogroup" x-data="{ value: $wire.$get(@js($model)) ?? '' }"
     @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif class="flex flex-wrap gap-1">
    @foreach ($fieldtype->options() as $value => $label)
        <button type="button" role="radio" :aria-checked="value === @js((string) $value)"
                @click="value = @js((string) $value); $wire.set(@js($model), value)"
                :class="value === @js((string) $value)
                    ? 'bg-accent-600 text-white ring-accent-600'
                    : 'bg-white text-zinc-700 ring-zinc-200 hover:bg-zinc-50'"
                @class(['cursor-pointer rounded-md px-3 py-2 text-sm font-medium ring-1 transition', 'ring-red-300' => $hasError])>
            {{ $label }}
        </button>
    @endforeach
</div>
