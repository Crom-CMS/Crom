@php($chosen = old('collections', $taxonomy?->collections() ?? []))
<div>
    <label for="tx-title" class="label">{{ __('Title') }}</label>
    <input id="tx-title" name="title" type="text" class="input mt-1" value="{{ old('title', $taxonomy?->title()) }}" required>
    @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
</div>
@unless ($taxonomy)
    <div>
        <label for="tx-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
        <input id="tx-handle" name="handle" type="text" class="input mt-1 font-mono" value="{{ old('handle') }}" placeholder="tags">
        <p class="help mt-1">{{ __('Also the handle of the field that holds these terms on entries.') }}</p>
        @error('handle') <p class="error mt-1">{{ $message }}</p> @enderror
    </div>
@endunless
<div>
    <label for="tx-route" class="label">{{ __('Term page URL') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
    <input id="tx-route" name="route" type="text" class="input mt-1 font-mono" value="{{ old('route', $taxonomy?->route()) }}" placeholder="/blog/tags/{slug}">
    <p class="help mt-1">{{ __('Leave empty if terms should not have their own pages.') }}</p>
    @error('route') <p class="error mt-1">{{ $message }}</p> @enderror
</div>
<fieldset>
    <legend class="label">{{ __('Collections') }}</legend>
    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
        @foreach ($collections as $handle => $title)
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="collections[]" value="{{ $handle }}" class="checkbox" @checked(in_array($handle, $chosen, true))> {{ $title }}
            </label>
        @endforeach
    </div>
    <p class="help mt-1">{{ __('Collections whose entries use these terms. None checked means all.') }}</p>
    @error('collections.*') <p class="error mt-1">{{ $message }}</p> @enderror
</fieldset>
