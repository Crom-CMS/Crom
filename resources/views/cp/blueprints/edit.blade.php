<x-crom::layout :title="$title">
    <x-crom::page-header :title="$title" :back="$back" :subtitle="'resources/blueprints/'.$key.'.yaml'">
        @if ($deleteUrl)
            <x-slot:actions>
                <form method="POST" action="{{ $deleteUrl }}" x-data @submit="if (! confirm(@js(__('Delete this blueprint? Entries using it switch to the collection\'s first blueprint.')))) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
                </form>
            </x-slot:actions>
        @endif
    </x-crom::page-header>

    @include('crom::cp.partials.blueprint-editor', ['state' => $state, 'fieldtypes' => $fieldtypes, 'fieldsets' => $fieldsets, 'saveUrl' => $saveUrl, 'tabbed' => true, 'note' => $note])
</x-crom::layout>
