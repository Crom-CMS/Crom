<x-crom::layout :title="$title">
    <x-crom::page-header :title="$title" :back="['url' => route('crom.fieldsets.index'), 'label' => __('Fieldsets')]"
                         :subtitle="$usages ? __('Used by :list', ['list' => implode(', ', $usages)]) : __('Not used by any blueprint yet.')">
        <x-slot:actions>
            <form method="POST" action="{{ route('crom.fieldsets.destroy', $handle) }}" x-data @submit="if (! confirm(@js(__('Delete this fieldset?')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-ghost text-red-600 hover:bg-red-50" @disabled($usages)><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
            </form>
        </x-slot:actions>
    </x-crom::page-header>

    @include('crom::cp.partials.blueprint-editor', ['state' => $state, 'fieldtypes' => $fieldtypes, 'fieldsets' => $fieldsets, 'saveUrl' => $saveUrl, 'tabbed' => false])
</x-crom::layout>
