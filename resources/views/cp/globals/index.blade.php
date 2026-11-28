<x-crom::layout :title="__('Globals')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Globals')" :subtitle="__('Site-wide content and settings.')">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New global') }}</button>
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.globals.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            <div>
                <label for="global-title" class="label">{{ __('Title') }}</label>
                <input id="global-title" name="title" type="text" value="{{ old('title') }}" required maxlength="100"
                       @class(['input mt-1', 'input-error' => $errors->has('title')])>
                @error('title')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="global-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                <input id="global-handle" name="handle" type="text" value="{{ old('handle') }}" placeholder="brand" maxlength="60"
                       @class(['input mt-1 font-mono', 'input-error' => $errors->has('handle')]) aria-describedby="global-handle-help">
                <p id="global-handle-help" class="help mt-1">{{ __('Used in templates:') }} <code>@{{ brand:field }}</code></p>
                @error('handle')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <p class="help mb-3">{{ __('After creating a global, you choose its fields, then fill in the values.') }}</p>
                <button type="submit" class="btn btn-primary">{{ __('Create global') }}</button>
            </div>
        </form>

        <div class="card divide-y divide-zinc-100">
            @forelse ($globals as $global)
                <a href="{{ route('crom.globals.edit', $global->handle()) }}" class="flex items-center gap-3 px-5 py-4 hover:bg-zinc-50">
                    <x-crom::icon name="globe" class="h-5 w-5 text-zinc-400" />
                    <span class="flex-1 font-medium">{{ $global->title() }}</span>
                    <span class="font-mono text-xs text-zinc-400">{{ $global->handle() }}</span>
                    <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                </a>
            @empty
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No global sets yet.') }}</p>
            @endforelse
        </div>
    </div>
</x-crom::layout>
