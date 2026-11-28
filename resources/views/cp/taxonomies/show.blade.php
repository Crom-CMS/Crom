<x-crom::layout :title="$taxonomy->title()">
    <div x-data="{ settings: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="$taxonomy->title()" :back="['url' => route('crom.taxonomies.index'), 'label' => __('Taxonomies')]"
                             :subtitle="$taxonomy->route() ? __('Term pages: :route', ['route' => $taxonomy->route()]) : __('Terms have no pages of their own.')">
            <x-slot:actions>
                <button type="button" class="btn btn-ghost" @click="settings = !settings"><x-crom::icon name="wrench" class="h-4 w-4" /> {{ __('Settings') }}</button>
                <a href="{{ route('crom.blueprints.edit', ['taxonomies', $taxonomy->handle(), $taxonomy->handle()]) }}" class="btn btn-ghost"><x-crom::icon name="blueprint" class="h-4 w-4" /> {{ __('Blueprint') }}</a>
                <a href="{{ route('crom.terms.create', $taxonomy->handle()) }}" class="btn btn-primary"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create term') }}</a>
            </x-slot:actions>
        </x-crom::page-header>

        <div x-cloak x-show="settings" class="card mb-6 p-5">
            <form method="POST" action="{{ route('crom.taxonomies.update', $taxonomy->handle()) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf @method('PUT')
                @include('crom::cp.taxonomies.settings-fields', ['taxonomy' => $taxonomy])
                <div class="flex items-center justify-between gap-3 sm:col-span-2">
                    <button type="submit" class="btn btn-primary">{{ __('Save settings') }}</button>
                </div>
            </form>
            <form method="POST" action="{{ route('crom.taxonomies.destroy', $taxonomy->handle()) }}" class="mt-4 border-t border-zinc-100 pt-4"
                  x-data @submit="if (! confirm(@js(__('Delete this taxonomy and all its terms? Entries keep their values but lose the links.')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete taxonomy') }}</button>
            </form>
        </div>

        <form method="GET" class="mb-4 max-w-sm" role="search">
            <label for="term-search" class="sr-only">{{ __('Search terms') }}</label>
            <input id="term-search" name="q" type="search" value="{{ $search }}" placeholder="{{ __('Search terms…') }}" class="input">
        </form>

        <div class="card overflow-hidden">
            @if ($terms->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">
                    {{ $search !== '' ? __('No matching terms.') : __('No terms yet. Create one here, or type new terms in an entry\'s field.') }}
                </p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Slug') }}</th>
                            <th scope="col">{{ __('Entries') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($terms as $term)
                            <tr>
                                <td><a href="{{ route('crom.terms.edit', [$taxonomy->handle(), $term->slug()]) }}" class="font-medium hover:text-accent-700">{{ $term->title() }}</a></td>
                                <td class="font-mono text-xs text-zinc-500">{{ $term->slug() }}</td>
                                <td class="text-zinc-600">{{ $counts[$term->slug()] ?? 0 }}</td>
                                <td class="text-right">
                                    @if ($term->url())
                                        <a href="{{ $term->url() }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><x-crom::icon name="eye" class="h-4 w-4" /> <span class="sr-only sm:not-sr-only">{{ __('View') }}</span></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-crom::layout>
