@php
    $structured = $errors->any() ? (bool) old('structured') : $collection->structured();
    $root = $errors->any() ? (bool) old('root') : $collection->expectsRoot();
    $dated = $errors->any() ? (bool) old('dated') : $collection->dated();
    $pages = $collection->handle() === 'pages';
@endphp
<div>
    <label for="collection-title" class="label">{{ __('Title') }}</label>
    <input id="collection-title" name="title" type="text" required class="input mt-1" value="{{ old('title', $collection->title()) }}">
    @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
</div>
<div>
    <label for="collection-route" class="label">{{ __('Route') }}</label>
    <input id="collection-route" name="route" type="text" class="input mt-1 font-mono" value="{{ old('route', $collection->route()) }}" placeholder="/{parent_uri}/{slug}">
    <p class="help mt-1">{{ __('Placeholders: {slug}, {parent_uri}, {year}, {month}, {day}.') }}</p>
    @error('route') <p class="error mt-1">{{ $message }}</p> @enderror
</div>
<div>
    <label for="collection-template" class="label">{{ __('Template') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
    <input id="collection-template" name="template" type="text" class="input mt-1 font-mono" value="{{ old('template', $collection->template()) }}" placeholder="default">
    @error('template') <p class="error mt-1">{{ $message }}</p> @enderror
</div>
<div class="space-y-3 sm:col-span-2">
    <label class="inline-flex items-center gap-2 text-sm">
        <input type="checkbox" name="dated" value="1" class="checkbox" @checked($dated)> {{ __('Dated entries') }}
    </label>
    @if ($pages)
        <input type="hidden" name="structured" value="1">
        <input type="hidden" name="root" value="1">
        <p class="help">{{ __('A collection named pages is the site’s page tree. Entries are nested, and one of them is the homepage at /.') }}</p>
    @else
        <div x-data="{ structured: {{ $structured ? 'true' : 'false' }} }" class="space-y-3">
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="structured" value="1" class="checkbox" x-model="structured" @checked($structured)> {{ __('Orderable tree') }}
            </label>
            <label class="inline-flex items-center gap-2 text-sm" x-show="structured" x-cloak>
                <input type="checkbox" name="root" value="1" class="checkbox" @checked($root)> {{ __('Expect a root page') }}
            </label>
            <p class="help" x-show="structured" x-cloak>{{ __('The root page is the homepage and is served at /.') }}</p>
        </div>
    @endif
</div>
