@php
    $mainTabs = $blueprint->mainTabs();
    $sidebar = $blueprint->sidebar();
    $isNew = $term === null;
    $tabErrors = $mainTabs->map(fn ($tab) => $tab->fields()->contains(fn ($f) => $errors->has('values.'.$f->handle()) || $errors->has('values.'.$f->handle().'.*')));
    $firstErrorTab = $tabErrors->filter()->keys()->first();
@endphp
<div x-data="cromDirtyForm()" @input="markDirty()" @change="markDirty()" @crom-saved.window="dirty = false"
     @keydown.window.ctrl.s.prevent="$wire.save()" @keydown.window.meta.s.prevent="$wire.save()">

    <x-crom::page-header
        :title="$isNew ? __('New term') : $term->title()"
        :back="['url' => route('crom.taxonomies.show', $taxonomyModel->handle()), 'label' => $taxonomyModel->title()]">
        <x-slot:actions>
            <span x-cloak x-show="dirty" class="text-xs text-amber-600">{{ __('Unsaved changes') }}</span>
            @if ($term?->url())
                <a href="{{ $term->url() }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">
                    <x-crom::icon name="eye" class="h-4 w-4" /> {{ __('View on site') }}
                </a>
            @endif
            <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn btn-primary">{{ $isNew ? __('Create') : __('Save') }}</button>
        </x-slot:actions>
    </x-crom::page-header>

    @if ($errors->any())
        <div class="mb-6 rounded-md bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">
            {{ __('Please fix the highlighted fields.') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div x-data="{ tab: @js($firstErrorTab ?? $mainTabs->keys()->first()) }" class="min-w-0">
            @if ($mainTabs->count() > 1)
                <div class="mb-4 flex gap-1 overflow-x-auto border-b border-zinc-200" role="tablist">
                    @foreach ($mainTabs as $handle => $tab)
                        <button type="button" role="tab" id="tab-{{ $handle }}" aria-controls="panel-{{ $handle }}"
                                :aria-selected="tab === @js($handle)" @click="tab = @js($handle)"
                                class="tab" :class="tab === @js($handle) ? 'tab-active' : ''">
                            {{ $tab->title() }}
                            @if ($tabErrors[$handle]) <span class="h-1.5 w-1.5 rounded-full bg-red-500" aria-label="{{ __('Has errors') }}"></span> @endif
                        </button>
                    @endforeach
                </div>
            @endif

            @foreach ($mainTabs as $handle => $tab)
                <section id="panel-{{ $handle }}" role="tabpanel" aria-labelledby="tab-{{ $handle }}" x-show="tab === @js($handle)" class="card p-5 sm:p-6" wire:key="panel-{{ $handle }}">
                    @include('crom::cp.partials.fields', ['fields' => $tab->fields(), 'sidebar' => false])
                </section>
            @endforeach
        </div>

        <aside class="space-y-6">
            @if ($sidebar)
                <div class="card space-y-6 p-5">
                    @include('crom::cp.partials.fields', ['fields' => $sidebar->fields(), 'sidebar' => true])
                </div>
            @endif

            @unless ($isNew)
                <div class="card space-y-3 p-5 text-sm">
                    <dl class="space-y-2">
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('URL') }}</dt><dd class="truncate font-mono text-xs">{{ $term->url() ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Published entries') }}</dt><dd>{{ $entriesCount }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Updated') }}</dt><dd>{{ $term->updatedAt()?->diffForHumans() }}</dd></div>
                    </dl>
                    <form method="POST" action="{{ route('crom.terms.destroy', [$taxonomyModel->handle(), $term->slug()]) }}"
                          x-data @submit="if (! confirm(@js(__('Delete this term? Entries keep the value but no longer show it.')))) $event.preventDefault()">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-ghost btn-sm w-full text-red-600 hover:bg-red-50 hover:text-red-700">
                            <x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete term') }}
                        </button>
                    </form>
                </div>
            @endunless
        </aside>
    </div>
</div>
