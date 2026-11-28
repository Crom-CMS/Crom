<div class="crom-field crom-field-{{ $field['type'] }}">
    @if ($field['type'] === 'toggle')
        <div class="flex items-center gap-2">
            {{ $field['input'] }}
            <label for="{{ $field['id'] }}" class="text-sm font-medium text-zinc-800">
                {{ $field['display'] }}@if ($field['required'])<span class="text-red-600" aria-hidden="true"> *</span>@endif
            </label>
        </div>
    @else
        @if (in_array($field['type'], ['radio', 'checkboxes'], true))
            <p class="mb-1 text-sm font-medium text-zinc-800">
                {{ $field['display'] }}@if ($field['required'])<span class="text-red-600" aria-hidden="true"> *</span>@endif
            </p>
        @else
            <label for="{{ $field['id'] }}" class="mb-1 block text-sm font-medium text-zinc-800">
                {{ $field['display'] }}@if ($field['required'])<span class="text-red-600" aria-hidden="true"> *</span>@endif
            </label>
        @endif
        {{ $field['input'] }}
    @endif
    @if ($field['instructions'])
        <p id="{{ $field['id'] }}-help" class="mt-1 text-sm text-zinc-500">{{ $field['instructions'] }}</p>
    @endif
    @if ($field['error'])
        <p id="{{ $field['id'] }}-error" class="mt-1 text-sm text-red-600">{{ $field['error'] }}</p>
    @endif
</div>
