<x-crom::layout :title="__('Utilities')">
    <x-crom::page-header :title="__('Utilities')" :subtitle="__('Maintenance tools for this Crom install.')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card" aria-labelledby="cache-heading">
            <h2 id="cache-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold">{{ __('Caches & index') }}</h2>
            <div class="space-y-4 p-5 text-sm text-zinc-600">
                <p>{{ __('Rebuild the Crom index after editing content files by hand, or clear compiled templates after a deployment.') }}</p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('crom.utilities.index.rebuild') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ __('Rebuild index') }}</button>
                    </form>
                    <form method="POST" action="{{ route('crom.utilities.caches.clear') }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary">{{ __('Clear caches') }}</button>
                    </form>
                    <form method="POST" action="{{ route('crom.utilities.search.rebuild') }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary">{{ __('Rebuild search') }}</button>
                    </form>
                </div>
                @if ($info['static_enabled'])
                    <div class="border-t border-zinc-100 pt-4">
                        <p class="mb-2">{{ __('Static cache') }}: {{ $info['static_strategy'] }} · {{ trans_choice(':count cached page|:count cached pages', $info['static_cached_pages'], ['count' => $info['static_cached_pages']]) }}</p>
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('crom.utilities.static.clear') }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">{{ __('Clear static cache') }}</button>
                            </form>
                            <form method="POST" action="{{ route('crom.utilities.static.warm') }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">{{ __('Warm static cache') }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <section class="card" aria-labelledby="mail-heading">
            <h2 id="mail-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold">{{ __('Test email') }}</h2>
            <form method="POST" action="{{ route('crom.utilities.mail') }}" class="space-y-3 p-5">
                @csrf
                <p class="text-sm text-zinc-600">{{ __('Sends a short message through the current mailer (:mailer).', ['mailer' => $info['mailer']]) }}</p>
                <div>
                    <label for="test-email" class="label">{{ __('Email address') }}</label>
                    <input id="test-email" name="email" type="email" value="{{ old('email', auth('crom')->user()?->email()) }}" required
                           @class(['input mt-1', 'input-error' => $errors->has('email')])>
                    @error('email')<p class="error mt-1">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn btn-secondary">{{ __('Send test email') }}</button>
            </form>
        </section>

        <section class="card" aria-labelledby="export-heading">
            <h2 id="export-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold">{{ __('Export') }}</h2>
            <div class="space-y-4 p-5 text-sm text-zinc-600">
                <p>{{ __('Download content/, blueprints/ and fieldsets/ as a zip archive. Form submissions and uploaded assets are not included.') }}</p>
                @if ($info['zip_available'])
                    <form method="POST" action="{{ route('crom.utilities.export') }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary">{{ __('Download zip') }}</button>
                    </form>
                @else
                    <p class="rounded-md bg-amber-50 px-3 py-2 text-amber-800 ring-1 ring-amber-200">{{ __('The PHP zip extension is not installed on this server.') }}</p>
                @endif
            </div>
        </section>

        <section class="card" aria-labelledby="info-heading">
            <h2 id="info-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold">{{ __('System info') }}</h2>
            <dl class="divide-y divide-zinc-100 text-sm">
                @foreach ([
                    __('Crom') => $info['crom'],
                    __('Laravel') => $info['laravel'],
                    __('PHP') => $info['php'],
                    __('Site URL') => $info['site_url'],
                    __('Mailer') => $info['mailer'],
                    __('Default storage') => $info['storage_default'],
                    __('Entries storage') => $info['storage_entries'],
                    __('Users storage') => $info['storage_users'],
                    __('Terms storage') => $info['storage_terms'],
                    __('Submissions storage') => $info['storage_submissions'],
                    __('Collections storage') => $info['storage_collections'],
                    __('Globals storage') => $info['storage_globals'],
                    __('Taxonomies storage') => $info['storage_taxonomies'],
                    __('Navigation storage') => $info['storage_navigation'],
                    __('Assets storage') => $info['storage_assets'],
                    __('content/ writable') => $info['content_writable'] ? __('Yes') : __('No'),
                    __('storage/ writable') => $info['storage_writable'] ? __('Yes') : __('No'),
                    __('public/storage link') => $info['storage_link'] ? __('Present') : __('Missing'),
                    __('Free disk') => $info['disk_free'] !== null ? number_format($info['disk_free'] / 1048576, 0).' MB' : __('Unknown'),
                    __('Scheduler (cron)') => $info['scheduler_active']
                        ? __('Active').($info['scheduler_last_run'] ? ' · '.$info['scheduler_last_run'] : '')
                        : __('Not detected — scheduled publishes still run lazily on site visits'),
                    __('Static cache') => $info['static_enabled']
                        ? $info['static_strategy'].' · '.$info['static_cached_pages']
                        : __('Off'),
                ] as $label => $value)
                    <div class="flex items-start justify-between gap-4 px-5 py-2.5">
                        <dt class="text-zinc-500">{{ $label }}</dt>
                        <dd class="text-right font-medium text-zinc-900 break-all">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
</x-crom::layout>
