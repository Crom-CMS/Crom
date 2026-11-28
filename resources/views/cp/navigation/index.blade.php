<x-crom::layout :title="__('Navigation')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Navigation')" :subtitle="__('Menus built by hand from entries, terms and links.')">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New menu') }}</button>
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.navigation.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            <div>
                <label for="menu-title" class="label">{{ __('Title') }}</label>
                <input id="menu-title" name="title" type="text" value="{{ old('title') }}" required maxlength="100"
                       @class(['input mt-1', 'input-error' => $errors->has('title')])>
                @error('title')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="menu-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                <input id="menu-handle" name="handle" type="text" value="{{ old('handle') }}" placeholder="main" maxlength="60"
                       @class(['input mt-1 font-mono', 'input-error' => $errors->has('handle')]) aria-describedby="menu-handle-help">
                <p id="menu-handle-help" class="help mt-1">{{ __('Used in templates:') }} <code>@{{ nav:main }}</code></p>
                @error('handle')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="btn btn-primary">{{ __('Create menu') }}</button>
            </div>
        </form>

        <div class="card overflow-hidden">
            @if ($menus->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No menus yet. Without a menu, the nav tag lists a collection\'s pages.') }}</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Handle') }}</th>
                            <th scope="col">{{ __('Items') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($menus as $menu)
                            <tr>
                                <td><a href="{{ route('crom.navigation.show', $menu->handle()) }}" class="font-medium hover:text-accent-700">{{ $menu->title() }}</a></td>
                                <td class="font-mono text-xs text-zinc-500">{{ $menu->handle() }}</td>
                                <td class="text-zinc-600">{{ $menu->itemCount() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-crom::layout>
