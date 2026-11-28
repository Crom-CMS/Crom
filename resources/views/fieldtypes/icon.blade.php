@php $options = array_values(array_filter(array_map('strval', (array) $fieldtype->config('options', [])))); @endphp
@if ($options)
<select id="{{ $id }}" wire:model="{{ $model }}"
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        @class(['input', 'input-error' => $hasError])>
    <option value="">{{ __('Select…') }}</option>
    @foreach ($options as $option)
        <option value="{{ $option }}">{{ $option }}</option>
    @endforeach
</select>
@else
<input id="{{ $id }}" type="text" wire:model="{{ $model }}" placeholder="{{ __('icon-name') }}"
       @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
       @if ($hasError) aria-invalid="true" @endif
       @class(['input font-mono', 'input-error' => $hasError])>
@endif
