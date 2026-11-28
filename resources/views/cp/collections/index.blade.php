<x-crom::layout :title="__('Collections')">
    <x-crom::page-header :title="__('Collections')" />

    <div class="card overflow-hidden">
        @if ($collections->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No collections yet. Add a YAML file to content/collections.') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Title') }}</th>
                        <th scope="col">{{ __('Entries') }}</th>
                        <th scope="col" class="hidden sm:table-cell">{{ __('Route') }}</th>
                        <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($collections as $collection)
                        <tr>
                            <td>
                                <a href="{{ route('crom.collections.show', $collection->handle()) }}" class="font-medium hover:text-accent-700">{{ $collection->title() }}</a>
                                @if ($collection->structured()) <span class="badge badge-draft ml-2">{{ __('Tree') }}</span> @endif
                            </td>
                            <td class="text-zinc-600">{{ $collection->entries()->count() }}</td>
                            <td class="hidden font-mono text-xs text-zinc-500 sm:table-cell">{{ $collection->route() ?? '—' }}</td>
                            <td class="text-right">
                                <a href="{{ route('crom.entries.create', $collection->handle()) }}" class="btn btn-secondary btn-sm"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create') }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-crom::layout>
