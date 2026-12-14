@php
    $mainTabs = $blueprint->mainTabs();
    $sidebar = $blueprint->sidebar();
    $published = $status === 'published';
    $inReview = $status === 'in_review';
    $isNew = $entry === null;
    $tabErrors = $mainTabs->map(fn ($tab) => $tab->fields()->contains(fn ($f) => $errors->has('values.'.$f->handle()) || $errors->has('values.'.$f->handle().'.*')));
    $firstErrorTab = $tabErrors->filter()->keys()->first();
    $shortcut = $published ? 'save' : 'saveDraft';
@endphp
<div x-data="cromEntryPreview()" @input="markDirty()" @change="markDirty()" @crom-saved.window="dirty = false"
     @keydown.window.ctrl.s.prevent="$wire.{{ $shortcut }}()" @keydown.window.meta.s.prevent="$wire.{{ $shortcut }}()"
     @keydown.window.ctrl.shift.p.prevent="toggle()" @keydown.window.meta.shift.p.prevent="toggle()">

    <x-crom::page-header
        :title="$isNew ? __('New entry') : ($values['title'] ?? __('Untitled'))"
        :back="['url' => route('crom.collections.show', $collectionModel->handle()), 'label' => $collectionModel->title()]">
        <x-slot:actions>
            <span x-cloak x-show="dirty" class="text-xs text-amber-600">{{ __('Unsaved changes') }}</span>
            @unless ($isNew)
                <x-crom::status :status="$displayStatus" />
            @endunless
            <button type="button" class="btn btn-ghost btn-sm" @click="toggle()" :aria-pressed="open">
                <x-crom::icon name="eye" class="h-4 w-4" /> {{ __('Preview') }}
            </button>
            @if ($previewUrl)
                <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">
                    <x-crom::icon name="external" class="h-4 w-4" /> {{ __('View on site') }}
                </a>
            @endif
            @if ($hasWorkingCopy)
                <button type="button" wire:click="discardChanges" wire:confirm="{{ __('Discard unpublished changes?') }}" wire:loading.attr="disabled" class="btn btn-secondary">{{ __('Discard changes') }}</button>
                @if ($canPublish)
                    <button type="button" wire:click="publishChanges" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Publish changes') }}</button>
                @endif
            @elseif ($published)
                <button type="button" wire:click="unpublish" wire:loading.attr="disabled" class="btn btn-secondary">{{ __('Unpublish') }}</button>
                <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Save') }}</button>
            @elseif ($reviewWorkflow && ! $canPublish)
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn btn-secondary">{{ __('Save draft') }}</button>
                <button type="button" wire:click="submitForReview" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Submit for review') }}</button>
            @elseif ($inReview && $canPublish)
                <button type="button" wire:click="requestChanges" wire:loading.attr="disabled" class="btn btn-secondary">{{ __('Request changes') }}</button>
                <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Publish') }}</button>
            @else
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn btn-secondary">{{ __('Save draft') }}</button>
                @if ($canPublish)
                    <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Publish') }}</button>
                @elseif ($reviewWorkflow)
                    <button type="button" wire:click="submitForReview" wire:loading.attr="disabled" class="btn btn-primary">{{ __('Submit for review') }}</button>
                @endif
            @endif
        </x-slot:actions>
    </x-crom::page-header>

    @if ($hasWorkingCopy)
        <div class="mb-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" role="status">
            {{ __('Unpublished changes') }} — {{ __('The live page is unchanged until you publish.') }}
        </div>
    @endif

    @if (! empty($reviewFeedback))
        <div class="mb-4 rounded-md bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-200" role="status">
            <span class="font-medium">{{ __('Changes requested') }}:</span> {{ $reviewFeedback }}
        </div>
    @endif

    @if (! empty($localizations))
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-zinc-500">{{ __('Localizations') }}:</span>
            @foreach ($localizations as $loc)
                @if ($loc['url'])
                    <a href="{{ $loc['url'] }}" @class([
                        'rounded-full px-2.5 py-0.5 text-xs font-medium ring-1',
                        'bg-accent-50 text-accent-800 ring-accent-200' => $loc['is_current'],
                        'bg-white text-zinc-700 ring-zinc-200 hover:bg-zinc-50' => ! $loc['is_current'],
                    ])>{{ $loc['name'] }} ({{ $loc['status'] }})</a>
                @elseif ($entry && ! $entry->originId())
                    <button type="button" wire:click="createLocalization('{{ $loc['handle'] }}')" class="rounded-full bg-zinc-50 px-2.5 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-100">
                        + {{ $loc['name'] }}
                    </button>
                @else
                    <span class="rounded-full px-2.5 py-0.5 text-xs text-zinc-400 ring-1 ring-zinc-100">{{ $loc['name'] }}</span>
                @endif
            @endforeach
            <a href="{{ route('crom.collections.translations', $collectionModel->handle()) }}" class="text-xs text-accent-600 hover:underline">{{ __('Translation status') }}</a>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-md bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">
            {{ __('Please fix the highlighted fields.') }}
        </div>
    @endif

    <div class="grid gap-6" :class="open ? 'xl:grid-cols-2' : ''">
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]" :class="open && 'xl:col-span-1'">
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
                    @if ($handle === 'seo' && ! empty($ogPreviewUrl))
                        <div class="mt-6 border-t border-zinc-200 pt-5 dark:border-zinc-800">
                            <h3 class="mb-2 text-sm font-semibold text-zinc-700 dark:text-zinc-200">{{ __('Generated social image preview') }}</h3>
                            <img src="{{ $ogPreviewUrl }}" alt="{{ __('Open Graph preview') }}" width="600" height="315" class="max-w-full rounded-lg border border-zinc-200 dark:border-zinc-700">
                            <p class="mt-2 text-xs text-zinc-500">{{ __('Used as og:image when no SEO image or featured image is set (configurable order).') }}</p>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        <aside class="space-y-6">
            <div class="card space-y-6 p-5">
                @if ($sidebar)
                    @include('crom::cp.partials.fields', ['fields' => $sidebar->fields(), 'sidebar' => true])
                @endif

                @if ($collectionModel->structured() && ! $isHomepage)
                    <div class="space-y-1.5">
                        <label for="field-parent" class="label">{{ __('Parent page') }}</label>
                        <select id="field-parent" wire:model="parent" class="input">
                            <option value="">{{ __('None (top level)') }}</option>
                            @foreach ($parentOptions as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if ($collectionModel->expectsRoot() && $collectionModel->structured() && ! $isNew)
                    <div class="space-y-2 border-t border-zinc-100 pt-4">
                        @if ($isHomepage)
                            <p class="flex items-center gap-2 text-sm font-medium text-accent-800">
                                <x-crom::icon name="home" class="h-4 w-4" /> {{ __('Homepage') }}
                            </p>
                            <p class="help">{{ __('This page is served at /.') }}</p>
                        @else
                            <button type="button" wire:click="setHomepage" wire:confirm="{{ __('Set this page as the homepage? It will be served at /.') }}" class="btn btn-secondary btn-sm w-full">
                                <x-crom::icon name="home" class="h-4 w-4" /> {{ __('Set as homepage') }}
                            </button>
                            <p class="help">{{ __('The homepage is the one page served at /.') }}</p>
                        @endif
                    </div>
                @endif

                @if ($reviewWorkflow && $inReview && $canPublish)
                    <div class="space-y-1.5">
                        <label for="review-comment" class="label">{{ __('Comment for author') }}</label>
                        <textarea id="review-comment" wire:model="reviewComment" rows="2" class="input" placeholder="{{ __('Optional note when requesting changes') }}"></textarea>
                    </div>
                @endif
            </div>

            @unless ($isNew)
                <div class="card space-y-3 p-5 text-sm">
                    <dl class="space-y-2">
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('URL') }}</dt><dd class="truncate font-mono text-xs">{{ $entry->url() ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('Updated') }}</dt><dd>{{ $entry->updatedAt()?->diffForHumans() }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ __('ID') }}</dt><dd class="truncate font-mono text-xs">{{ $entry->id() }}</dd></div>
                    </dl>
                    <button type="button" wire:click="delete" wire:confirm="{{ __('Delete this entry? This cannot be undone.') }}" class="btn btn-ghost btn-sm w-full text-red-600 hover:bg-red-50 hover:text-red-700">
                        <x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete entry') }}
                    </button>
                </div>
            @endunless

            @if ($revisionsEnabled && ! $isNew)
                <div class="card space-y-3 p-5 text-sm" x-data="{ open: false }">
                    <button type="button" class="flex w-full items-center justify-between font-medium" @click="open = !open">
                        <span>{{ __('Revision history') }}</span>
                        <span class="text-zinc-400" x-text="open ? '−' : '+'"></span>
                    </button>
                    <div x-show="open" x-cloak class="space-y-3">
                        @forelse ($revisions as $revision)
                            <div class="rounded-md border border-zinc-100 p-2" wire:key="rev-{{ $revision->id() }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="font-medium capitalize">{{ str_replace('_', ' ', $revision->action()) }}</div>
                                        <div class="text-xs text-zinc-500">{{ $revision->date()->diffForHumans() }}
                                            @if ($revision->user()) — {{ $revision->user()->name() }} @endif
                                        </div>
                                        @if ($revision->message())
                                            <p class="mt-1 text-xs text-zinc-600">{{ $revision->message() }}</p>
                                        @endif
                                    </div>
                                    <button type="button" wire:click="restoreRevision('{{ $revision->id() }}')" wire:confirm="{{ __('Restore this revision?') }}" class="btn btn-ghost btn-sm text-xs">{{ __('Restore') }}</button>
                                </div>
                            </div>
                        @empty
                            <p class="text-zinc-500">{{ __('No revisions yet.') }}</p>
                        @endforelse

                        @if ($revisions->count() >= 2)
                            <div class="space-y-2 border-t border-zinc-100 pt-3">
                                <div class="font-medium">{{ __('Compare') }}</div>
                                <select wire:model.live="diffFrom" class="input text-xs">
                                    <option value="">{{ __('From…') }}</option>
                                    @foreach ($revisions as $revision)
                                        <option value="{{ $revision->id() }}">{{ $revision->date()->toDateTimeString() }} ({{ $revision->action() }})</option>
                                    @endforeach
                                </select>
                                <select wire:model.live="diffTo" class="input text-xs">
                                    <option value="">{{ __('To…') }}</option>
                                    @foreach ($revisions as $revision)
                                        <option value="{{ $revision->id() }}">{{ $revision->date()->toDateTimeString() }} ({{ $revision->action() }})</option>
                                    @endforeach
                                </select>
                                @if ($diff)
                                    <ul class="max-h-48 space-y-1 overflow-y-auto text-xs">
                                        @foreach ($diff as $change)
                                            <li class="rounded bg-zinc-50 px-2 py-1 font-mono">{{ $change['summary'] }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </aside>
    </div>

    <div x-cloak x-show="open" class="card flex min-h-[28rem] flex-col overflow-hidden">
        <div class="flex items-center justify-between gap-2 border-b border-zinc-200 px-4 py-2 text-sm dark:border-zinc-800">
            <span class="font-medium">{{ __('Live preview') }}</span>
            <div class="flex items-center gap-2">
                <button type="button" class="btn btn-ghost btn-sm" @click="refresh()" :disabled="loading">{{ __('Refresh') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" @click="open = false">{{ __('Close') }}</button>
            </div>
        </div>
        <iframe x-ref="frame" title="{{ __('Live preview') }}" class="min-h-[24rem] w-full flex-1 bg-white"></iframe>
    </div>
    </div>
</div>
