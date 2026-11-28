<x-crom::layout :title="$resource->title()">
    <x-crom::page-header :title="$resource->title()">
        <x-slot:actions>
            @unless ($resource->readOnly())
                @if (auth('crom')->user()?->can('resources.'.$resource->handle().'.create'))
                    <a href="{{ route('crom.resources.create', $resource->handle()) }}" class="btn btn-primary">
                        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create') }}
                    </a>
                @endif
            @endunless
        </x-slot:actions>
    </x-crom::page-header>

    @livewire('crom-resource-list', ['resource' => $resource->handle()])
</x-crom::layout>
