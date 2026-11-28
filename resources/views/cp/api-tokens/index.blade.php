<x-crom::layout :title="__('API tokens')">
    <x-crom::page-header :title="__('API tokens')">
        <x-slot:actions>
            <p class="text-sm text-zinc-500">{{ __('Tokens authenticate the REST API. The plain token is shown once.') }}</p>
        </x-slot:actions>
    </x-crom::page-header>

    @if ($plain)
        <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100" role="status">
            <p class="font-medium">{{ __('Copy your new token now — you will not see it again.') }}</p>
            <code class="mt-2 block break-all rounded bg-white/80 px-3 py-2 font-mono text-xs dark:bg-zinc-900">{{ $plain }}</code>
        </div>
    @endif

    <div class="mb-8 card p-5">
        <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ __('Create token') }}</h2>
        <form method="POST" action="{{ route('crom.api-tokens.store') }}" class="grid gap-4 sm:grid-cols-2">
            @csrf
            <div class="sm:col-span-2">
                <label class="label" for="name">{{ __('Name') }}</label>
                <input id="name" name="name" type="text" required class="input" value="{{ old('name') }}" placeholder="{{ __('CI / headless app') }}">
                @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="abilities">{{ __('Abilities') }}</label>
                <select id="abilities" name="abilities[]" multiple class="input min-h-[7rem]">
                    @foreach (['read', 'write', 'collections', 'entries', 'taxonomies', 'globals', 'navigation', 'assets', 'sites', 'search', 'forms', 'entries:write', 'terms:write', 'forms:write'] as $ability)
                        <option value="{{ $ability }}" @selected(collect(old('abilities', ['read']))->contains($ability))>{{ $ability }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-zinc-500">{{ __('Hold Ctrl/Cmd to select multiple. “read” / “write” cover all resources.') }}</p>
            </div>
            <div>
                <label class="label" for="expires_at">{{ __('Expires') }}</label>
                <input id="expires_at" name="expires_at" type="datetime-local" class="input" value="{{ old('expires_at') }}">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="btn btn-primary">{{ __('Create token') }}</button>
            </div>
        </form>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('Name') }}</th>
                    <th scope="col">{{ __('Abilities') }}</th>
                    <th scope="col">{{ __('Last used') }}</th>
                    <th scope="col">{{ __('Expires') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tokens as $token)
                    <tr>
                        <td class="font-medium">{{ $token->name() }}</td>
                        <td class="text-zinc-600"><code class="text-xs">{{ implode(', ', $token->abilities()) }}</code></td>
                        <td class="text-zinc-600">{{ $token->lastUsedAt()?->diffForHumans() ?? '—' }}</td>
                        <td class="text-zinc-600">{{ $token->expiresAt()?->toDayDateTimeString() ?? __('Never') }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('crom.api-tokens.destroy', $token->id()) }}" x-data @submit="if (! confirm(@js(__('Revoke this token?')))) $event.preventDefault()">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50">{{ __('Revoke') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-8 text-center text-zinc-500">{{ __('No API tokens yet.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-crom::layout>
