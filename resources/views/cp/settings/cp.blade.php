<x-crom::layout :title="__('Settings')">
    <x-crom::page-header :title="__('Settings')" :subtitle="__('Site-wide configuration.')" />
    @include('crom::cp.settings.partials.tabs')

    <form method="POST" action="{{ route('crom.settings.update', 'cp') }}" class="card max-w-xl space-y-4 p-5">
        @csrf
        @method('PUT')
        <h2 class="text-sm font-semibold">{{ __('Control panel appearance') }}</h2>
        <div>
            <label class="label" for="name">{{ __('CP name') }}</label>
            <input id="name" name="name" type="text" class="input" value="{{ old('name', $cp['name'] ?? 'Crom') }}">
        </div>
        <div>
            <label class="label" for="logo">{{ __('CP logo path') }}</label>
            <input id="logo" name="logo" type="text" class="input font-mono" value="{{ old('logo', $cp['logo'] ?? '') }}" placeholder="branding/cp-logo.svg">
            <p class="help mt-1">{{ __('Asset path relative to the assets disk.') }}</p>
        </div>
        <div>
            <label class="label" for="accent">{{ __('Accent colour') }}</label>
            <input id="accent" name="accent" type="text" class="input font-mono" value="{{ old('accent', $cp['accent'] ?? '#4f46e5') }}" placeholder="#4f46e5">
            @error('accent') <p class="error">{{ $message }}</p> @enderror
            <p class="help mt-1">{{ __('Must meet WCAG AA contrast against white.') }}</p>
        </div>
        <div>
            <label class="label" for="login_background">{{ __('Login background image') }}</label>
            <input id="login_background" name="login_background" type="text" class="input font-mono" value="{{ old('login_background', $cp['login_background'] ?? '') }}">
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="hide_branding" value="1" class="checkbox" @checked(old('hide_branding', $cp['hide_branding'] ?? false))>
            {{ __('Hide Crom branding') }}
        </label>
        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
    </form>
</x-crom::layout>
