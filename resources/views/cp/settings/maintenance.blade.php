<x-crom::layout :title="__('Settings')">
    <x-crom::page-header :title="__('Settings')" :subtitle="__('Site-wide configuration.')" />
    @include('crom::cp.settings.partials.tabs')

    <form method="POST" action="{{ route('crom.settings.update', 'maintenance') }}" class="card max-w-3xl space-y-4 p-5">
        @csrf
        @method('PUT')
        <p class="text-sm text-zinc-600">{{ __('Shows a 503 page to guests. Logged-in control panel users and the CP itself are never blocked. Does not use artisan down.') }}</p>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="enabled" value="1" class="checkbox" @checked(old('enabled', $maintenance['enabled'] ?? false))>
            {{ __('Enable maintenance mode') }}
        </label>
        <div>
            <label class="label" for="message">{{ __('Message') }}</label>
            <textarea id="message" name="message" rows="3" class="input">{{ old('message', $maintenance['message'] ?? '') }}</textarea>
        </div>
        <div>
            <label class="label" for="template">{{ __('Custom HTML template') }}</label>
            <textarea id="template" name="template" rows="8" class="input font-mono text-xs" placeholder="{{ __('Leave empty for the built-in page.') }}">{{ old('template', $maintenance['template'] ?? '') }}</textarea>
            <p class="help mt-1">{{ __('Insert the message with') }} <code>@{{ message }}</code>.</p>
        </div>
        <div>
            <label class="label" for="allowed_ips">{{ __('Allowed IPs') }}</label>
            <input id="allowed_ips" name="allowed_ips" type="text" class="input font-mono" value="{{ old('allowed_ips', implode(', ', $maintenance['allowed_ips'] ?? [])) }}" placeholder="127.0.0.1, 203.0.113.10">
            <p class="help mt-1">{{ __('Comma-separated. These IPs can browse the front end while maintenance is on.') }}</p>
        </div>
        <div>
            <label class="label" for="retry_after">{{ __('Retry-After (seconds)') }}</label>
            <input id="retry_after" name="retry_after" type="number" min="0" max="86400" class="input" value="{{ old('retry_after', $maintenance['retry_after'] ?? 3600) }}">
        </div>
        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
    </form>
</x-crom::layout>
