@php
    $sidebar = $blueprint->sidebar();
@endphp
<div
    x-data="{ dirty: false }"
    x-on:crom-saved.window="dirty = false"
    @keydown.meta.s.window.prevent="$wire.save()"
    @keydown.ctrl.s.window.prevent="$wire.save()"
>
    <x-crom::page-header
        :title="$record ? $resourceModel->titleOf($record) : __('New :resource', ['resource' => $resourceModel->title()])"
        :back="['url' => route('crom.resources.show', $resourceModel->handle()), 'label' => $resourceModel->title()]"
    >
        <x-slot:actions>
            @unless ($resourceModel->readOnly())
                <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled">{{ __('Save') }}</button>
                @if ($record)
                    <button type="button" class="btn btn-danger" wire:click="delete" wire:confirm="{{ __('Delete this item? This cannot be undone.') }}">{{ __('Delete') }}</button>
                @endif
            @endunless
            @if ($record && $resourceModel->url($record))
                <a href="{{ $resourceModel->url($record) }}" target="_blank" rel="noopener" class="btn btn-ghost"><x-crom::icon name="external" class="h-4 w-4" /> {{ __('View') }}</a>
            @endif
        </x-slot:actions>
    </x-crom::page-header>

    <div class="grid gap-6 lg:grid-cols-[1fr_16rem]" @input="dirty = true" @change="dirty = true">
        <div class="space-y-6">
            @foreach ($blueprint->mainTabs() as $tab)
                <section class="card p-5">
                    <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500">{{ $tab->title() }}</h2>
                    @include('crom::cp.partials.fields', ['fields' => $tab->fields(), 'sidebar' => false])
                </section>
            @endforeach
        </div>
        @if ($sidebar)
            <aside class="space-y-4">
                <div class="card p-4">
                    @include('crom::cp.partials.fields', ['fields' => $sidebar->fields(), 'sidebar' => true])
                </div>
            </aside>
        @endif
    </div>

    <div x-cloak x-show="dirty" class="fixed bottom-4 left-1/2 z-30 -translate-x-1/2 rounded-full bg-zinc-900 px-4 py-2 text-sm text-white shadow-lg dark:bg-zinc-100 dark:text-zinc-900">
        {{ __('Unsaved changes') }}
    </div>
</div>
