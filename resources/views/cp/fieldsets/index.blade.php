<x-crom::layout :title="__('Fieldsets')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Fieldsets')" :subtitle="__('Reusable groups of fields that blueprints can link to.')">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New fieldset') }}</button>
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.fieldsets.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            @csrf
            <div>
                <label for="fs-title" class="label">{{ __('Title') }}</label>
                <input id="fs-title" name="title" type="text" class="input mt-1" value="{{ old('title') }}" required>
                @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="fs-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                <input id="fs-handle" name="handle" type="text" class="input mt-1 font-mono" value="{{ old('handle') }}" placeholder="address">
                @error('handle') <p class="error mt-1">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primary">{{ __('Create') }}</button>
        </form>

        <div class="card overflow-x-auto">
            @if ($fieldsets)
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Handle') }}</th>
                            <th scope="col">{{ __('Fields') }}</th>
                            <th scope="col">{{ __('Used by') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fieldsets as $fieldset)
                            <tr>
                                <td><a href="{{ $fieldset['url'] }}" class="font-medium hover:text-accent-700">{{ $fieldset['title'] }}</a></td>
                                <td class="font-mono text-xs text-zinc-500">{{ $fieldset['handle'] }}</td>
                                <td class="text-zinc-600">{{ $fieldset['fields'] }}</td>
                                <td class="text-zinc-600">{{ trans_choice('{0} Nothing|{1} 1 blueprint|[2,*] :count blueprints', $fieldset['usages']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="px-5 py-8 text-center text-sm text-zinc-500">{{ __('No fieldsets yet. Create one for fields you reuse, like an address or a call to action.') }}</p>
            @endif
        </div>
    </div>
</x-crom::layout>
