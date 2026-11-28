<x-crom::layout :title="__('Taxonomies')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Taxonomies')" :subtitle="__('Tags, categories and other ways to group entries.')">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New taxonomy') }}</button>
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.taxonomies.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            @include('crom::cp.taxonomies.settings-fields', ['taxonomy' => null])
            <div class="sm:col-span-2">
                <button type="submit" class="btn btn-primary">{{ __('Create taxonomy') }}</button>
            </div>
        </form>

        <div class="card overflow-hidden">
            @if ($taxonomies->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No taxonomies yet. Create one to tag entries.') }}</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Terms') }}</th>
                            <th scope="col" class="hidden sm:table-cell">{{ __('Collections') }}</th>
                            <th scope="col" class="hidden sm:table-cell">{{ __('Route') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($taxonomies as $taxonomy)
                            <tr>
                                <td><a href="{{ route('crom.taxonomies.show', $taxonomy->handle()) }}" class="font-medium hover:text-accent-700">{{ $taxonomy->title() }}</a></td>
                                <td class="text-zinc-600">{{ $taxonomy->terms()->count() }}</td>
                                <td class="hidden text-zinc-600 sm:table-cell">{{ $taxonomy->collections() ? implode(', ', array_map(fn ($h) => $collections[$h] ?? $h, $taxonomy->collections())) : __('All') }}</td>
                                <td class="hidden font-mono text-xs text-zinc-500 sm:table-cell">{{ $taxonomy->route() ?? '—' }}</td>
                                <td class="text-right">
                                    <a href="{{ route('crom.terms.create', $taxonomy->handle()) }}" class="btn btn-secondary btn-sm"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create term') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-crom::layout>
