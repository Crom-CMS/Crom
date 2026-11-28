@php
    $valuePath = preg_replace('/^values\./', '', $model);
    $blocks = array_values((array) data_get($values ?? [], $valuePath, []));
    $sets = $fieldtype->sets();
    $setOptions = $fieldtype->setOptions();
@endphp
<div id="{{ $id }}" class="space-y-3"
     x-data="cromReplicatorField({ model: @js($model), empties: @js(collect($sets)->mapWithKeys(fn ($set, $handle) => [$handle => $fieldtype->emptyBlock($handle)])->all()), max: @js($fieldtype->maxSets()) })"
     @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    @forelse ($blocks as $i => $block)
        @php $type = (string) ($block['type'] ?? ''); @endphp
        @continue(! isset($sets[$type]))
        <div class="rounded-md bg-zinc-50/80 p-4 ring-1 ring-zinc-200" wire:key="{{ $id }}-block-{{ $i }}-{{ $type }}"
             x-data="{ open: @js(! $fieldtype->config('collapse')) }">
            <div class="mb-3 flex items-center gap-2">
                <button type="button" class="icon-btn" @click="open = !open" :aria-expanded="open" aria-label="{{ __('Toggle block') }}">
                    <x-crom::icon name="chevron-down" class="h-4 w-4 transition" x-bind:class="open ? '' : '-rotate-90'" />
                </button>
                <span class="min-w-0 flex-1 text-sm font-semibold text-zinc-800">{{ $sets[$type]['display'] }}</span>
                <button type="button" class="icon-btn" @click="move({{ $i }}, -1)" x-show="{{ $i }} > 0" aria-label="{{ __('Move up') }}">
                    <x-crom::icon name="chevron-up" class="h-4 w-4" />
                </button>
                <button type="button" class="icon-btn hover:text-red-600" @click="remove({{ $i }})" aria-label="{{ __('Remove block') }}">
                    <x-crom::icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <div class="grid grid-cols-12 gap-x-4 gap-y-4" x-show="open">
                @foreach ($sets[$type]['fields'] as $nested)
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
        <p class="text-sm text-zinc-500">{{ __('No blocks yet.') }}</p>
    @endforelse

    @if ($setOptions !== [])
        <div class="flex flex-wrap gap-2" x-show="canAdd">
            @foreach ($setOptions as $option)
                <button type="button" class="btn btn-ghost btn-sm" @click="add(@js($option['handle']))">
                    <x-crom::icon name="plus" class="h-4 w-4" /> {{ $option['display'] }}
                </button>
            @endforeach
        </div>
    @else
        <p class="text-sm text-zinc-500">{{ __('Define sets in the blueprint (sets YAML).') }}</p>
    @endif
</div>
