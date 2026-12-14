<x-crom::layout :title="$collection->title()">
    <div x-data="{ settings: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="$collection->title()">
            <x-slot:actions>
                @if ($canConfigure)
                    <button type="button" class="btn btn-ghost" @click="settings = !settings"><x-crom::icon name="wrench" class="h-4 w-4" /> {{ __('Settings') }}</button>
                @endif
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

        @if ($canConfigure)
            <div x-cloak x-show="settings" class="card mb-6 p-5">
                <form method="POST" action="{{ route('crom.collections.update', $collection->handle()) }}" class="grid gap-4 sm:grid-cols-2">
                    @csrf @method('PUT')
                    @include('crom::cp.collections.settings-fields')
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn btn-primary">{{ __('Save settings') }}</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('crom.collections.destroy', $collection->handle()) }}" class="mt-4 border-t border-zinc-100 pt-4"
                      x-data @submit="if (! confirm(@js(__('Delete this collection and all of its entries? Blueprints are kept. This cannot be undone.')))) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete collection') }}</button>
                </form>
            </div>
        @endif

        @if ($view === 'tree')
            @include('crom::cp.collections.tree')
        @else
            <livewire:crom-entry-list :collection="$collection->handle()" />
        @endif
    </div>
</x-crom::layout>
