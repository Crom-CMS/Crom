<x-crom::layout :title="$collection->title()">
    <x-crom::page-header :title="$collection->title()">
        <x-slot:actions>
            @if ($collection->structured())
                <div class="inline-flex rounded-md shadow-sm" role="group" aria-label="{{ __('View') }}">
                    <a href="{{ route('crom.collections.show', $collection->handle()) }}" @class(['btn btn-sm rounded-r-none', 'btn-primary' => $view === 'tree', 'btn-secondary' => $view !== 'tree']) @if($view === 'tree') aria-current="page" @endif>
                        <x-crom::icon name="tree" class="h-4 w-4" /> {{ __('Tree') }}
                    </a>
                    <a href="{{ route('crom.collections.show', [$collection->handle(), 'view' => 'list']) }}" @class(['btn btn-sm -ml-px rounded-l-none', 'btn-primary' => $view === 'list', 'btn-secondary' => $view !== 'list']) @if($view === 'list') aria-current="page" @endif>
                        <x-crom::icon name="list" class="h-4 w-4" /> {{ __('List') }}
                    </a>
                </div>
            @endif
            @php($blueprints = $collection->blueprintHandles())
            @if (count($blueprints) > 1)
                <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                    <button type="button" class="btn btn-primary" @click="open = !open" :aria-expanded="open">
                        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create entry') }} <x-crom::icon name="chevron-down" class="h-4 w-4" />
                    </button>
                    <div x-cloak x-show="open" x-transition class="absolute right-0 z-10 mt-2 w-48 rounded-lg bg-white p-1 shadow-lg ring-1 ring-zinc-200">
                        @foreach ($blueprints as $handle)
                            <a href="{{ route('crom.entries.create', [$collection->handle(), 'blueprint' => $handle]) }}" class="menu-item">{{ \Illuminate\Support\Str::headline($handle) }}</a>
                        @endforeach
                    </div>
                </div>
            @else
                <a href="{{ route('crom.entries.create', $collection->handle()) }}" class="btn btn-primary"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create entry') }}</a>
            @endif
        </x-slot:actions>
    </x-crom::page-header>

    @if ($view === 'tree')
        @include('crom::cp.collections.tree')
    @else
        <livewire:crom-entry-list :collection="$collection->handle()" />
    @endif
</x-crom::layout>
