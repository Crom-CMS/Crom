<x-crom::layout :title="$user ? $user->name() : __('Create user')">
    <x-crom::page-header :title="$user ? $user->name() : __('Create user')" :back="['url' => route('crom.users.index'), 'label' => __('Users')]" />

    <form method="POST" action="{{ $user ? route('crom.users.update', $user->id()) : route('crom.users.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($user) @method('PUT') @endif

        <div class="card space-y-6 p-6">
            @foreach ([['name', __('Name'), 'text', 'name'], ['email', __('Email'), 'email', 'email']] as [$name, $label, $type, $autocomplete])
                <div class="space-y-1.5">
                    <label for="{{ $name }}" class="label">{{ $label }} <span class="text-red-500" aria-hidden="true">*</span></label>
                    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $user?->{$name}()) }}" required autocomplete="{{ $autocomplete }}"
                           @class(['input', 'input-error' => $errors->has($name)]) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                    @error($name) <p id="{{ $name }}-error" class="error">{{ $message }}</p> @enderror
                </div>
            @endforeach

            <div class="grid gap-6 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <label for="password" class="label">{{ $user ? __('New password') : __('Password') }}</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" @unless($user) required @endunless
                           @class(['input', 'input-error' => $errors->has('password')]) aria-describedby="password-help">
                    @error('password') <p class="error">{{ $message }}</p> @enderror
                    <p id="password-help" class="help">{{ $user ? __('Leave empty to keep the current password.') : __('At least 8 characters.') }}</p>
                </div>
                <div class="space-y-1.5">
                    <label for="password_confirmation" class="label">{{ __('Confirm password') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="input">
                </div>
            </div>
        </div>

        <div class="card space-y-4 p-6">
            <h2 class="text-sm font-semibold">{{ __('Access') }}</h2>

            @if (auth('crom')->user()?->isSuper())
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="super" value="0">
                    <input type="checkbox" name="super" value="1" class="mt-0.5 rounded border-zinc-300 text-accent-600 focus:ring-accent-500"
                           @checked(old('super', $user?->isSuper() ?? false))>
                    <span>
                        <span class="font-medium">{{ __('Super admin') }}</span>
                        <span class="mt-0.5 block text-zinc-500">{{ __('Bypasses every permission check.') }}</span>
                    </span>
                </label>
                @error('super') <p class="error">{{ $message }}</p> @enderror
            @elseif ($user?->isSuper())
                <p class="help">{{ __('This user is a super admin.') }}</p>
                <input type="hidden" name="super" value="1">
            @else
                <input type="hidden" name="super" value="0">
            @endif

            <div>
                <p class="label mb-2">{{ __('Groups') }}</p>
                @error('groups') <p class="error mb-2">{{ $message }}</p> @enderror
                @if ($groups->isEmpty())
                    <p class="help">{{ __('No groups yet.') }} <a href="{{ route('crom.groups.create') }}" class="text-accent-700 hover:underline">{{ __('Create a group') }}</a></p>
                @else
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($groups as $group)
                            <label class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-zinc-50">
                                <input type="checkbox" name="groups[]" value="{{ $group->handle() }}" class="rounded border-zinc-300 text-accent-600 focus:ring-accent-500"
                                       @checked(in_array($group->handle(), old('groups', $user?->groups() ?? []), true))>
                                <span>{{ $group->title() }} <span class="font-mono text-xs text-zinc-400">{{ $group->handle() }}</span></span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>

            <details class="rounded-md border border-zinc-200 p-3">
                <summary class="cursor-pointer text-sm font-medium">{{ __('Direct permissions') }}</summary>
                <p class="mt-2 text-sm text-zinc-500">{{ __('Optional extras on top of the user’s groups.') }}</p>
                @php($selected = old('permissions', $user?->permissions() ?? []))
                <div class="mt-4 max-h-80 space-y-4 overflow-y-auto">
                    @foreach ($catalog as $section => $items)
                        <fieldset>
                            <legend class="text-xs font-semibold uppercase tracking-wider text-zinc-400">{{ $section }}</legend>
                            <div class="mt-2 grid gap-1 sm:grid-cols-2">
                                @foreach ($items as $item)
                                    <label class="flex items-center gap-2 px-1 py-1 text-sm">
                                        <input type="checkbox" name="permissions[]" value="{{ $item['key'] }}" class="rounded border-zinc-300 text-accent-600 focus:ring-accent-500"
                                               @checked(in_array($item['key'], $selected, true))>
                                        <span>{{ $item['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </details>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('crom.users.index') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ $user ? __('Save') : __('Create user') }}</button>
        </div>
    </form>
</x-crom::layout>
