<x-crom::layout :title="__('Dashboard')">
    <x-crom::page-header :title="__('Dashboard')" :subtitle="__('Welcome back, :name.', ['name' => auth('crom')->user()?->name()])">
        <x-slot:actions>
            <div x-data="cromWidgets(@js($widgets))" class="relative">
                <button type="button" class="btn btn-ghost btn-sm" @click="open = !open" :aria-expanded="open">{{ __('Widgets') }}</button>
                <div x-cloak x-show="open" @click.outside="open = false" class="absolute right-0 z-10 mt-1 w-52 rounded-lg bg-white p-2 shadow-lg ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                    @foreach ($allWidgets as $widget)
                        <label class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800">
                            <input type="checkbox" class="checkbox" value="{{ $widget }}" x-model="selected" @change="save">
                            {{ ($addonWidgets[$widget]['title'] ?? null) ?: __([
                                'recent' => 'Recently updated',
                                'drafts' => 'Drafts',
                                'counts' => 'Collection counts',
                                'create' => 'Create',
                            ][$widget] ?? $widget) }}
                        </label>
                    @endforeach
                </div>
            </div>
        </x-slot:actions>
    </x-crom::page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        @if ($waitingReview->isNotEmpty())
            <section class="card lg:col-span-3" aria-labelledby="review-heading">
                <h2 id="review-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Waiting for review') }}</h2>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($waitingReview as $entry)
                        <li>
                            <a href="{{ route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium">{{ $entry->title() }}</span>
                                    <span class="block text-xs text-zinc-500">{{ $entry->collection()?->title() }} · {{ $entry->updatedAt()?->diffForHumans() }}</span>
                                </span>
                                <x-crom::status :status="$entry->displayStatus()" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (in_array('recent', $widgets, true))
            <section class="card lg:col-span-2" aria-labelledby="recent-heading">
                <h2 id="recent-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Recently updated') }}</h2>
                @if ($recent->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('Nothing here yet. Create your first entry.') }}</p>
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($recent as $entry)
                            <li>
                                <a href="{{ route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium">{{ $entry->title() }}</span>
                                        <span class="block text-xs text-zinc-500">{{ $entry->collection()?->title() }} · {{ $entry->updatedAt()?->diffForHumans() }}</span>
                                    </span>
                                    <x-crom::status :status="$entry->displayStatus()" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if (in_array('create', $widgets, true))
            <section class="card" aria-labelledby="create-heading">
                <h2 id="create-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Create') }}</h2>
                <div class="space-y-2 p-5">
                    @forelse ($collections as $collection)
                        <a href="{{ route('crom.entries.create', $collection->handle()) }}" class="btn btn-secondary w-full justify-start">
                            <x-crom::icon name="plus" class="h-4 w-4" />
                            {{ __('New :item', ['item' => \Illuminate\Support\Str::singular($collection->title())]) }}
                        </a>
                    @empty
                        <p class="text-sm text-zinc-500">{{ __('No collections yet. Run php artisan crom:install.') }}</p>
                    @endforelse
                </div>
            </section>
        @endif

        @if (in_array('drafts', $widgets, true))
            <section class="card lg:col-span-2" aria-labelledby="drafts-heading">
                <h2 id="drafts-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Drafts') }}</h2>
                @if ($drafts->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No drafts right now.') }}</p>
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($drafts as $entry)
                            <li>
                                <a href="{{ route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $entry->title() }}</span>
                                    <span class="text-xs text-zinc-500">{{ $entry->collection()?->title() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if (in_array('counts', $widgets, true))
            <section class="card" aria-labelledby="counts-heading">
                <h2 id="counts-heading" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Collection counts') }}</h2>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($counts as $row)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm">
                            <a href="{{ route('crom.collections.show', $row['collection']->handle()) }}" class="min-w-0 flex-1 font-medium hover:text-accent-700">{{ $row['collection']->title() }}</a>
                            <span class="text-zinc-500">{{ $row['published'] }}/{{ $row['total'] }}</span>
                            @if ($row['drafts'] > 0)
                                <span class="badge badge-draft">{{ $row['drafts'] }} {{ __('drafts') }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No collections yet.') }}</li>
                    @endforelse
                </ul>
            </section>
        @endif

        @foreach ($addonWidgets ?? [] as $handle => $widget)
            @if (in_array($handle, $widgets, true))
                <section class="card" aria-labelledby="addon-widget-{{ $handle }}">
                    <h2 id="addon-widget-{{ $handle }}" class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ $widget['title'] ?? $handle }}</h2>
                    <div class="p-5 text-sm">
                        @if (! empty($widget['view']))
                            @include($widget['view'])
                        @elseif (! empty($widget['render']) && is_callable($widget['render']))
                            {!! ($widget['render'])() !!}
                        @endif
                    </div>
                </section>
            @endif
        @endforeach
    </div>
</x-crom::layout>
