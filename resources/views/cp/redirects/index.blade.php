<x-crom::layout :title="__('Redirects & 404s')">
    <x-crom::page-header :title="__('Redirects & 404s')">
        <x-slot:actions>
            <p class="help max-w-md text-right">{{ __('Manage permanent redirects and review recent missing pages.') }}</p>
        </x-slot:actions>
    </x-crom::page-header>

    <div class="grid gap-8 lg:grid-cols-2">
        <section class="card space-y-4 p-5">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ __('Redirects') }}</h2>
            <form method="post" action="{{ route('crom.redirects.store') }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto]">
                @csrf
                <div>
                    <label class="label" for="from">{{ __('From') }}</label>
                    <input id="from" name="from" type="text" class="input font-mono" placeholder="/old-path" required value="{{ old('from') }}">
                    @error('from') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="to">{{ __('To') }}</label>
                    <input id="to" name="to" type="text" class="input font-mono" placeholder="/new-path" required value="{{ old('to') }}">
                    @error('to') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="input">
                        <option value="301">301</option>
                        <option value="302">302</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn btn-primary">{{ __('Add') }}</button>
                </div>
            </form>

            <ul class="divide-y divide-zinc-100">
                @forelse ($redirects as $redirect)
                    <li class="flex items-center gap-3 py-3 text-sm">
                        <span class="font-mono text-zinc-800">{{ $redirect->from }}</span>
                        <span class="text-zinc-400">→</span>
                        <span class="min-w-0 flex-1 truncate font-mono text-zinc-600">{{ $redirect->to }}</span>
                        <span class="badge">{{ $redirect->status }}</span>
                        <form method="post" action="{{ route('crom.redirects.destroy') }}" onsubmit="return confirm(@js(__('Delete this redirect?')))">
                            @csrf @method('DELETE')
                            <input type="hidden" name="from" value="{{ $redirect->from }}">
                            <button type="submit" class="icon-btn hover:text-red-600" aria-label="{{ __('Delete') }}"><x-crom::icon name="trash" class="h-4 w-4" /></button>
                        </form>
                    </li>
                @empty
                    <li class="py-6 text-sm text-zinc-500">{{ __('No redirects yet.') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="card space-y-4 p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ __('404 log') }}</h2>
                <form method="post" action="{{ route('crom.redirects.clear-log') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm" @disabled($notFound->isEmpty())>{{ __('Clear log') }}</button>
                </form>
            </div>
            <ul class="divide-y divide-zinc-100">
                @forelse ($notFound as $hit)
                    <li class="space-y-2 py-3 text-sm">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-zinc-800">{{ $hit['uri'] }}</span>
                            <span class="badge">{{ $hit['hits'] }}×</span>
                            <span class="text-xs text-zinc-400">{{ $hit['last_seen'] ?? '' }}</span>
                        </div>
                        <form method="post" action="{{ route('crom.redirects.promote') }}" class="flex gap-2">
                            @csrf
                            <input type="hidden" name="from" value="{{ $hit['uri'] }}">
                            <input type="text" name="to" class="input font-mono" placeholder="/new-path" required>
                            <button type="submit" class="btn btn-secondary btn-sm shrink-0">{{ __('Redirect') }}</button>
                        </form>
                    </li>
                @empty
                    <li class="py-6 text-sm text-zinc-500">{{ __('No 404s recorded yet.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-crom::layout>
