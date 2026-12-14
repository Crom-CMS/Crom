<x-crom::layout :title="__('Collections')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }}, title: @js(old('title', '')), handle: @js(old('handle', '')), auto: {{ old('handle') ? 'false' : 'true' }} }">
        <x-crom::page-header :title="__('Collections')" :subtitle="__('Groups of entries, like pages, posts or projects.')">
            <x-slot:actions>
                @if ($canCreate)
                    <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New collection') }}</button>
                @endif
            </x-slot:actions>
        </x-crom::page-header>

        @if ($canCreate)
            <form x-cloak x-show="creating" method="POST" action="{{ route('crom.collections.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-2">
                @csrf
                <div>
                    <label for="collection-title" class="label">{{ __('Title') }}</label>
                    <input id="collection-title" name="title" type="text" required class="input mt-1" x-model="title"
                           @input="if (auto) handle = title.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/^[^a-z]+/, '')">
                    @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="collection-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                    <input id="collection-handle" name="handle" type="text" class="input mt-1 font-mono" x-model="handle" @input="auto = false" placeholder="blog">
                    @error('handle') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="collection-route" class="label">{{ __('Route') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                    <input id="collection-route" name="route" type="text" class="input mt-1 font-mono" value="{{ old('route') }}" placeholder="/blog/{slug}">
                    <p class="help mt-1">{{ __('Where entries are served. Leave empty to add it later.') }}</p>
                    @error('route') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <p x-cloak x-show="handle === 'pages'" class="help sm:col-span-2">{{ __('A collection named pages is the site’s page tree. It is ordered and nested, and one entry is the homepage at /.') }}</p>
                <div class="sm:col-span-2">
                    <button type="submit" class="btn btn-primary">{{ __('Create collection') }}</button>
                </div>
            </form>
        @endif

        <div class="card overflow-hidden">
            @if ($collections->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No collections yet.') }}</p>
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
                                    @if ($collection->handle() === 'pages') <span class="badge badge-published ml-2">{{ __('Site pages') }}</span> @endif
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
    </div>
</x-crom::layout>
