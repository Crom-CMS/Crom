<x-crom::layout :title="__('Settings')">
    <x-crom::page-header :title="__('Settings')" :subtitle="__('Site-wide configuration.')" />
    @include('crom::cp.settings.partials.tabs')

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('crom.settings.update', 'email') }}" class="card space-y-4 p-5">
            @csrf
            @method('PUT')
            <h2 class="text-sm font-semibold">{{ __('From address') }}</h2>
            <p class="text-sm text-zinc-600">{{ __('Overrides mail.from at runtime. SMTP passwords and API keys stay in .env.') }}</p>
            <div>
                <label class="label" for="from_name">{{ __('From name') }}</label>
                <input id="from_name" name="from_name" type="text" class="input" value="{{ old('from_name', $email['from_name'] ?? '') }}">
                @error('from_name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="from_address">{{ __('From address') }}</label>
                <input id="from_address" name="from_address" type="email" class="input" value="{{ old('from_address', $email['from_address'] ?? '') }}">
                @error('from_address') <p class="error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </form>

        <section class="card space-y-4 p-5">
            <h2 class="text-sm font-semibold">{{ __('Mailer status') }}</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Driver') }}</dt><dd class="font-mono">{{ $mailer['driver'] }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Host') }}</dt><dd class="font-mono">{{ $mailer['host'] ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Credentials set') }}</dt><dd>{{ $mailer['has_credentials'] ? __('Yes') : __('No') }}</dd></div>
            </dl>
            <form method="POST" action="{{ route('crom.settings.email.test') }}" class="space-y-3 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                @csrf
                <div>
                    <label class="label" for="test-email">{{ __('Send test email') }}</label>
                    <input id="test-email" name="email" type="email" class="input" value="{{ old('email', auth('crom')->user()?->email()) }}" required>
                    @error('email') <p class="error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn btn-secondary">{{ __('Send test email') }}</button>
            </form>
        </section>
    </div>
</x-crom::layout>
