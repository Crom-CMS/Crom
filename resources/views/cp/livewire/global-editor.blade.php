@php($tabs = $blueprint->tabs())
@php($hasFields = $blueprint->fields()->isNotEmpty())
<div x-data="cromDirtyForm()" @input="markDirty()" @change="markDirty()" @crom-saved.window="dirty = false"
     @keydown.window.ctrl.s.prevent="$wire.save()" @keydown.window.meta.s.prevent="$wire.save()">
    <x-crom::page-header :title="$global->title()" :back="['url' => $backUrl ?? route('crom.globals.index'), 'label' => $backLabel ?? __('Globals')]">
        <x-slot:actions>
            <a href="{{ route('crom.blueprints.edit', ['globals', $global->handle(), $global->blueprintHandle()]) }}" class="btn btn-ghost"><x-crom::icon name="blueprint" class="h-4 w-4" /> {{ __('Fields') }}</a>
            <span x-cloak x-show="dirty" class="text-xs text-amber-600">{{ __('Unsaved changes') }}</span>
            @if ($hasFields)
                <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Save') }}</button>
            @endif
        </x-slot:actions>
    </x-crom::page-header>

    @if (! $hasFields)
        <div class="card space-y-3 p-6 text-sm text-zinc-600">
            <p>{{ __('This global set has no fields yet.') }}</p>
            <a href="{{ route('crom.blueprints.edit', ['globals', $global->handle(), $global->blueprintHandle()]) }}" class="btn btn-primary"><x-crom::icon name="blueprint" class="h-4 w-4" /> {{ __('Add fields') }}</a>
        </div>
    @else
        <div x-data="{ tab: @js($tabs->keys()->first()) }">
            @if ($tabs->count() > 1)
                <div class="mb-4 flex gap-1 overflow-x-auto border-b border-zinc-200" role="tablist">
                    @foreach ($tabs as $handle => $tab)
                        <button type="button" role="tab" id="tab-{{ $handle }}" :aria-selected="tab === @js($handle)" @click="tab = @js($handle)"
                                class="tab" :class="tab === @js($handle) ? 'tab-active' : ''">{{ $tab->title() }}</button>
                    @endforeach
                </div>
            @endif
            @foreach ($tabs as $handle => $tab)
                <section role="tabpanel" aria-labelledby="tab-{{ $handle }}" x-show="tab === @js($handle)" class="card p-5 sm:p-6" wire:key="panel-{{ $handle }}">
                    @include('crom::cp.partials.fields', ['fields' => $tab->fields(), 'sidebar' => false])
                </section>
            @endforeach
        </div>
    @endif

    @unless (isset(\Crom\Stores\File\FileGlobalRepository::BUILT_IN[$global->handle()]))
        <form method="POST" action="{{ route('crom.globals.destroy', $global->handle()) }}" class="mt-6"
              x-data @submit="if (! confirm(@js(__('Delete this global set? Templates that use it will lose these values.')))) $event.preventDefault()">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete global') }}</button>
        </form>
    @endunless
</div>
