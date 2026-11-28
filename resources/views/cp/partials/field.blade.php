@php
    $model = $model ?? ('values.'.$field->handle());
    $id = 'field-'.str_replace(['.', '_'], '-', preg_replace('/^values\./', '', $model));
    $fieldtype = $field->fieldtype();
    $error = $errors->first($model) ?: $errors->first($model.'.*');
    $span = ($nested ?? false) || $sidebar ? 'col-span-12' : [
        25 => 'col-span-12 md:col-span-3',
        33 => 'col-span-12 md:col-span-4',
        50 => 'col-span-12 md:col-span-6',
        66 => 'col-span-12 md:col-span-8',
        75 => 'col-span-12 md:col-span-9',
        100 => 'col-span-12',
    ][$field->width()];
    $conditions = $field->conditions();
    $describedBy = trim(($field->instructions() ? $id.'-help ' : '').($error ? $id.'-error' : ''));
    $valuePath = preg_replace('/^values\./', '', $model);
    $meta = $fieldtype->preload(data_get($values ?? [], $valuePath));
    $loc = ($fieldMeta ?? [])[$field->handle()] ?? null;
    $locked = (bool) ($loc['locked'] ?? false);
    $inherited = (bool) ($loc['inherited'] ?? false);
@endphp
<div class="{{ $span }} min-w-0 space-y-1.5" wire:key="{{ $id }}"
     @if ($conditions) x-data x-show="Crom.when($wire.values, @js($conditions))" @endif>
    @unless (in_array($fieldtype->handle(), ['toggle', 'section', 'hidden'], true))
        <div class="flex flex-wrap items-center gap-2">
            <label for="{{ $id }}" id="{{ $id }}-label" class="label">
                {{ $field->display() }}
                @if ($field->isRequired()) <span class="text-red-500" aria-hidden="true">*</span> @endif
            </label>
            @if ($inherited)
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-zinc-500">{{ __('Inherited') }}</span>
                <button type="button" wire:click="resetField('{{ $field->handle() }}')" class="text-[10px] font-medium text-accent-600 hover:underline">{{ __('Reset to origin') }}</button>
            @elseif ($loc && ($loc['localizable'] ?? false) && ! $locked)
                <button type="button" wire:click="resetField('{{ $field->handle() }}')" class="text-[10px] font-medium text-zinc-500 hover:underline">{{ __('Reset to origin') }}</button>
            @endif
            @if ($locked)
                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-amber-700">{{ $loc['badge'] ?? __('From origin') }}</span>
            @endif
        </div>
    @endunless

    <div @class(['pointer-events-none opacity-60' => $locked])>
        @include($fieldtype->view(), [
            'field' => $field,
            'fieldtype' => $fieldtype,
            'model' => $model,
            'id' => $id,
            'meta' => $meta,
            'hasError' => (bool) $error,
            'describedBy' => $describedBy,
            'disabled' => $locked,
        ])
    </div>

    @if ($locked)
        <p class="help">{{ $loc['help'] ?? __('This field is not localizable. It always comes from the origin entry.') }}</p>
    @elseif ($field->instructions())
        <p id="{{ $id }}-help" class="help">{{ $field->instructions() }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="error" role="alert">{{ $error }}</p>
    @endif
</div>
