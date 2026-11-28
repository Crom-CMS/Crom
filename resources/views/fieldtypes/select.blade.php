<select id="{{ $id }}" wire:model="{{ $model }}"
        @if ($fieldtype->multiple()) multiple size="{{ min(8, max(3, count($fieldtype->options()))) }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        @class(['input', 'input-error' => $hasError])>
    @unless ($fieldtype->multiple())
        <option value="">{{ $fieldtype->config('placeholder', __('Select…')) }}</option>
    @endunless
    @foreach ($fieldtype->options() as $value => $label)
        <option value="{{ $value }}">{{ $label }}</option>
    @endforeach
</select>
