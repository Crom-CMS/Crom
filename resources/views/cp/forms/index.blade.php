<x-crom::layout :title="__('Forms')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Forms')" :subtitle="__('Contact forms, newsletters and other forms visitors fill in.')">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New form') }}</button>
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.forms.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            <div>
                <label for="form-title" class="label">{{ __('Title') }}</label>
                <input id="form-title" name="title" type="text" value="{{ old('title') }}" required maxlength="100"
                       @class(['input mt-1', 'input-error' => $errors->has('title')])>
                @error('title')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="form-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                <input id="form-handle" name="handle" type="text" value="{{ old('handle') }}" placeholder="contact" maxlength="60"
                       @class(['input mt-1 font-mono', 'input-error' => $errors->has('handle')]) aria-describedby="form-handle-help">
                <p id="form-handle-help" class="help mt-1">{{ __('Used in templates:') }} <code>@{{ form:contact }}</code></p>
                @error('handle')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <p class="help mb-3">{{ __('New forms start with name, email and message fields. Change them in the form\'s blueprint.') }}</p>
                <button type="submit" class="btn btn-primary">{{ __('Create form') }}</button>
            </div>
        </form>

        <div class="card overflow-hidden">
            @if ($forms->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No forms yet.') }}</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Handle') }}</th>
                            <th scope="col">{{ __('Submissions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($forms as $form)
                            <tr>
                                <td><a href="{{ route('crom.forms.show', $form->handle()) }}" class="font-medium hover:text-accent-700">{{ $form->title() }}</a></td>
                                <td class="font-mono text-xs text-zinc-500">{{ $form->handle() }}</td>
                                <td class="text-zinc-600">{{ $form->storesSubmissions() ? $form->submissionCount() : __('Not stored') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-crom::layout>
