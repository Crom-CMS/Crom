@php
    $valuePath = preg_replace('/^values\./', '', $model);
    $rows = array_values((array) data_get($values ?? [], $valuePath, []));
@endphp
<div id="{{ $id }}" class="space-y-3"
     x-data="cromGridField({ model: @js($model), emptyRow: @js($fieldtype->emptyRow()), max: @js($fieldtype->maxRows()) })"
     @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    @forelse ($rows as $i => $row)
        <div class="rounded-md bg-zinc-50/80 p-4 ring-1 ring-zinc-200" wire:key="{{ $id }}-row-{{ $i }}">
            <div class="mb-3 flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-zinc-400">{{ __('Row :n', ['n' => $i + 1]) }}</span>
                <button type="button" class="icon-btn hover:text-red-600" @click="remove({{ $i }})" aria-label="{{ __('Remove row') }}">
                    <x-crom::icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <div class="grid grid-cols-12 gap-x-4 gap-y-4">
                @foreach ($fieldtype->fields() as $nested)
                    @include('crom::cp.partials.field', [
                        'field' => $nested,
                        'model' => $model.'.'.$i.'.'.$nested->handle(),
                        'sidebar' => true,
                        'nested' => true,
                        'errors' => $errors,
                        'values' => $values ?? [],
                    ])
                @endforeach
            </div>
        </div>
    @empty
        <p class="text-sm text-zinc-500">{{ __('No rows yet.') }}</p>
    @endforelse

    <button type="button" class="btn btn-ghost btn-sm" x-show="canAdd" @click="add()">
        <x-crom::icon name="plus" class="h-4 w-4" />
        {{ $fieldtype->config('add_row') ?: __('Add row') }}
    </button>
</div>
