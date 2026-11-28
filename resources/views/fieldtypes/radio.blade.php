<div id="{{ $id }}" role="radiogroup" aria-labelledby="{{ $id }}-label"
     @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
     @class(['flex gap-2', 'flex-wrap gap-x-6' => $fieldtype->config('inline'), 'flex-col' => ! $fieldtype->config('inline')])>
    @foreach ($fieldtype->options() as $value => $label)
        <label class="inline-flex items-center gap-2 text-sm text-zinc-800">
            <input type="radio" name="{{ $id }}" value="{{ $value }}" wire:model="{{ $model }}" class="radio">
            {{ $label }}
        </label>
    @endforeach
</div>
