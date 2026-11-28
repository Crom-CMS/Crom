<x-crom::layout :title="$resource->title()">
    @livewire('crom-resource-editor', ['resource' => $resource->handle(), 'id' => $id])
</x-crom::layout>
