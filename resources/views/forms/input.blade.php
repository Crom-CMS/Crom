@php
    $control = 'block w-full rounded-md border px-3 py-2 text-zinc-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 '
        .($field['error'] ? 'border-red-400' : 'border-zinc-300');
    $describedBy = trim(($field['instructions'] ? $field['id'].'-help ' : '').($field['error'] ? $field['id'].'-error' : ''));
@endphp
@switch($field['type'])
    @case('textarea')
    @case('markdown')
        <textarea id="{{ $field['id'] }}" name="{{ $field['name'] }}" rows="{{ $field['rows'] }}" class="{{ $control }}"
            @if ($field['placeholder']) placeholder="{{ $field['placeholder'] }}" @endif
            @if ($field['required']) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($field['error']) aria-invalid="true" @endif>{{ is_array($field['value']) ? '' : $field['value'] }}</textarea>
        @break

    @case('select')
        <select id="{{ $field['id'] }}" name="{{ $field['name'] }}" class="{{ $control }}"
            @if ($field['multiple']) multiple @endif
            @if ($field['required']) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($field['error']) aria-invalid="true" @endif>
            @unless ($field['multiple'])
                <option value="">{{ $field['placeholder'] ?: '—' }}</option>
            @endunless
            @foreach ($field['options'] as $option)
                <option value="{{ $option['value'] }}" @selected($option['selected'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
        @break

    @case('radio')
    @case('checkboxes')
        <div class="space-y-2" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            @foreach ($field['options'] as $i => $option)
                <label class="flex items-center gap-2 text-zinc-700">
                    <input type="{{ $field['type'] === 'radio' ? 'radio' : 'checkbox' }}" name="{{ $field['name'] }}" value="{{ $option['value'] }}"
                        id="{{ $field['id'] }}-{{ $i }}" class="h-4 w-4 border-zinc-300 text-indigo-600 focus:ring-indigo-500"
                        @checked($option['selected'])
                        @if ($field['required'] && $field['type'] === 'radio') required @endif>
                    <span>{{ $option['label'] }}</span>
                </label>
            @endforeach
        </div>
        @break

    @case('toggle')
        <input type="hidden" name="{{ $field['name'] }}" value="0">
        <input type="checkbox" id="{{ $field['id'] }}" name="{{ $field['name'] }}" value="1"
            class="h-4 w-4 rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500"
            @checked($field['checked'])
            @if ($field['required']) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        @break

    @case('files')
        <input type="file" id="{{ $field['id'] }}" name="{{ $field['name'] }}" class="{{ $control }}"
            @if ($field['multiple']) multiple @endif
            @if ($field['accept']) accept="{{ $field['accept'] }}" @endif
            @if ($field['required']) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($field['error']) aria-invalid="true" @endif>
        @break

    @default
        @php
            $type = match ($field['type']) {
                'integer' => 'number',
                'date' => 'date',
                default => in_array($field['input_type'], ['email', 'url', 'tel', 'number', 'password', 'text'], true) ? $field['input_type'] : 'text',
            };
        @endphp
        <input type="{{ $type }}" id="{{ $field['id'] }}" name="{{ $field['name'] }}" value="{{ is_array($field['value']) ? '' : $field['value'] }}" class="{{ $control }}"
            @if ($field['type'] === 'integer') step="1" @endif
            @if ($field['placeholder']) placeholder="{{ $field['placeholder'] }}" @endif
            @if ($field['required']) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($field['error']) aria-invalid="true" @endif>
@endswitch
