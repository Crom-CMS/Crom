<x-crom::layout :title="$entry ? $entry->title() : __('New entry')">
    <livewire:crom-entry-editor
        :collection="$collection->handle()"
        :entry-id="$entry?->id()"
        :blueprint="$blueprint"
        :parent="$parent" />
</x-crom::layout>
