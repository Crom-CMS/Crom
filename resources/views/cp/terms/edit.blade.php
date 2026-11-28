<x-crom::layout :title="$slug ? $taxonomy->title() : __('New term')">
    <livewire:crom-term-editor :taxonomy="$taxonomy->handle()" :slug="$slug" />
</x-crom::layout>
