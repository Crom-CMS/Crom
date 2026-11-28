<x-crom::layout :title="__('Settings')">
    <x-crom::page-header :title="__('Settings')" :subtitle="__('Site-wide configuration.')" />
    @include('crom::cp.settings.partials.tabs')

    @if ($locked)
        <div class="card mb-6 p-5 text-sm text-zinc-600">
            <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ __('Sites are managed in config') }}</p>
            <p class="mt-2">{{ __('config/crom.php defines crom.sites, so this list is read-only. Set crom.sites to null to manage sites here.') }}</p>
            <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($sites as $handle => $site)
                    <li class="flex flex-wrap gap-3 py-2 font-mono text-xs">
                        <span class="font-semibold">{{ $handle }}</span>
                        <span>{{ $site['name'] }}</span>
                        <span>{{ $site['locale'] }} / {{ $site['lang'] }}</span>
                        <span>{{ $site['url'] }}</span>
                        <span>{{ $site['direction'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @else
        <form method="POST" action="{{ route('crom.settings.update', 'sites') }}" class="card space-y-4 p-5">
            @csrf
            @method('PUT')
            <p class="text-sm text-zinc-600">{{ __('Each site needs a unique handle, locale, language and URL (path or absolute).') }}</p>

            <div class="space-y-4" x-data="{ rows: @js(old('sites', collect($sites)->map(fn ($s, $h) => array_merge(['handle' => $h], $s))->values()->all() ?: [['handle' => 'default', 'name' => 'Default', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr']])) }">
                <template x-for="(row, index) in rows" :key="index">
                    <div class="grid gap-2 rounded-md border border-zinc-200 p-3 dark:border-zinc-700 sm:grid-cols-6">
                        <div>
                            <label class="label">{{ __('Handle') }}</label>
                            <input type="text" class="input font-mono" :name="`sites[${index}][handle]`" x-model="row.handle" required>
                        </div>
                        <div>
                            <label class="label">{{ __('Name') }}</label>
                            <input type="text" class="input" :name="`sites[${index}][name]`" x-model="row.name" required>
                        </div>
                        <div>
                            <label class="label">{{ __('Locale') }}</label>
                            <input type="text" class="input font-mono" :name="`sites[${index}][locale]`" x-model="row.locale" required>
                        </div>
                        <div>
                            <label class="label">{{ __('Lang') }}</label>
                            <input type="text" class="input font-mono" :name="`sites[${index}][lang]`" x-model="row.lang" required>
                        </div>
                        <div>
                            <label class="label">{{ __('URL') }}</label>
                            <input type="text" class="input font-mono" :name="`sites[${index}][url]`" x-model="row.url" required>
                        </div>
                        <div>
                            <label class="label">{{ __('Direction') }}</label>
                            <select class="input" :name="`sites[${index}][direction]`" x-model="row.direction">
                                <option value="ltr">LTR</option>
                                <option value="rtl">RTL</option>
                            </select>
                        </div>
                    </div>
                </template>
                <button type="button" class="btn btn-secondary" @click="rows.push({ handle: '', name: '', locale: 'en_US', lang: 'en', url: '/', direction: 'ltr' })">{{ __('Add site') }}</button>
            </div>

            @error('sites') <p class="error">{{ $message }}</p> @enderror
            @error('confirm_delete') <p class="error">{{ $message }}</p> @enderror

            <div class="flex flex-wrap gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                <button type="submit" class="btn btn-primary">{{ __('Save sites') }}</button>
            </div>
        </form>

        @if (count($sites) > 1 || $enabled)
            <section class="card mt-6 space-y-3 p-5">
                <h2 class="text-sm font-semibold">{{ __('Multisite conversion') }}</h2>
                <p class="text-sm text-zinc-600">{{ __('Adding a second site usually means moving content into per-site folders. Preview the dry-run, then run the conversion.') }}</p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('crom.settings.multisite.preview') }}">
                        @csrf
                        <input type="hidden" name="site" value="{{ $defaultHandle }}">
                        <button type="submit" class="btn btn-secondary">{{ __('Dry-run preview') }}</button>
                    </form>
                    <form method="POST" action="{{ route('crom.settings.multisite.run') }}" onsubmit="return confirm(@js(__('Run crom:multisite now?')))">
                        @csrf
                        <input type="hidden" name="site" value="{{ $defaultHandle }}">
                        <button type="submit" class="btn btn-primary">{{ __('Run conversion') }}</button>
                    </form>
                </div>
                @if (session('crom.multisite_preview'))
                    <pre class="overflow-x-auto rounded-md bg-zinc-950 p-3 text-xs text-zinc-100">{{ session('crom.multisite_preview') }}</pre>
                @endif
            </section>
        @endif

        @if (count($sites) > 0)
            <section class="card mt-6 space-y-3 p-5">
                <h2 class="text-sm font-semibold">{{ __('Delete a site') }}</h2>
                <p class="text-sm text-zinc-600">{{ __('Removes the site from the list only. Content files are never deleted silently.') }}</p>
                <form method="POST" action="{{ route('crom.settings.update', 'sites') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PUT')
                    @foreach ($sites as $handle => $site)
                        <input type="hidden" name="sites[{{ $loop->index }}][handle]" value="{{ $handle }}">
                        <input type="hidden" name="sites[{{ $loop->index }}][name]" value="{{ $site['name'] }}">
                        <input type="hidden" name="sites[{{ $loop->index }}][locale]" value="{{ $site['locale'] }}">
                        <input type="hidden" name="sites[{{ $loop->index }}][lang]" value="{{ $site['lang'] }}">
                        <input type="hidden" name="sites[{{ $loop->index }}][url]" value="{{ $site['url'] }}">
                        <input type="hidden" name="sites[{{ $loop->index }}][direction]" value="{{ $site['direction'] }}">
                    @endforeach
                    <div>
                        <label class="label" for="delete_handle">{{ __('Site handle') }}</label>
                        <select id="delete_handle" name="delete_handle" class="input" required>
                            @foreach ($sites as $handle => $site)
                                <option value="{{ $handle }}">{{ $handle }} — {{ $site['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="confirm_delete" value="1" class="checkbox">
                        {{ __('I confirm deletion (content is kept on disk)') }}
                    </label>
                    <button type="submit" class="btn btn-danger">{{ __('Delete site') }}</button>
                </form>
            </section>
        @endif
    @endif
</x-crom::layout>
