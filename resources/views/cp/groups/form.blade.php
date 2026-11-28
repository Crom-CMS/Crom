<x-crom::layout :title="$group ? $group->title() : __('New group')">
    <x-crom::page-header :title="$group ? $group->title() : __('New group')" :back="['url' => route('crom.groups.index'), 'label' => __('Groups')]" />

    <form method="POST" action="{{ $group ? route('crom.groups.update', $group->handle()) : route('crom.groups.store') }}" class="space-y-6">
        @csrf
        @if ($group) @method('PUT') @endif

        <div class="card grid max-w-3xl gap-4 p-6 sm:grid-cols-2">
            <div>
                <label for="title" class="label">{{ __('Title') }}</label>
                <input id="title" name="title" type="text" value="{{ old('title', $group?->title()) }}" required maxlength="100"
                       @class(['input mt-1', 'input-error' => $errors->has('title')])>
                @error('title')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="handle" class="label">{{ __('Handle') }}</label>
                <input id="handle" name="handle" type="text" value="{{ old('handle', $group?->handle()) }}" @if($group) disabled @endif maxlength="60"
                       @class(['input mt-1 font-mono', 'input-error' => $errors->has('handle')]) placeholder="editors">
                @error('handle')<p class="error mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="card p-6">
            <h2 class="text-sm font-semibold">{{ __('Permissions') }}</h2>
            <p class="mt-1 text-sm text-zinc-500">{{ __('A broader permission covers its children (for example, “collections” includes every collection action).') }}</p>
            @error('permissions')<p class="error mt-2">{{ $message }}</p>@enderror

            @php($selected = old('permissions', $group?->permissions() ?? []))
            <div class="mt-6 space-y-8">
                @foreach ($catalog as $section => $items)
                    <fieldset>
                        <legend class="text-xs font-semibold uppercase tracking-wider text-zinc-400">{{ $section }}</legend>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($items as $item)
                                <label class="flex items-start gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-zinc-50">
                                    <input type="checkbox" name="permissions[]" value="{{ $item['key'] }}" class="mt-0.5 rounded border-zinc-300 text-accent-600 focus:ring-accent-500"
                                           @checked(in_array($item['key'], $selected, true))>
                                    <span>
                                        <span class="font-medium text-zinc-800">{{ $item['label'] }}</span>
                                        <span class="mt-0.5 block font-mono text-[11px] text-zinc-400">{{ $item['key'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($group)
                <button type="submit" form="delete-group" class="btn btn-ghost text-red-600" onclick="return confirm(@js(__('Delete this group?')))">{{ __('Delete') }}</button>
            @else
                <span></span>
            @endif
            <div class="flex gap-2">
                <a href="{{ route('crom.groups.index') }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ $group ? __('Save') : __('Create group') }}</button>
            </div>
        </div>
    </form>

    @if ($group)
        <form id="delete-group" method="POST" action="{{ route('crom.groups.destroy', $group->handle()) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-crom::layout>
