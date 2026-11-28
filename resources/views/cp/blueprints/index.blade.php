<x-crom::layout :title="__('Blueprints')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Blueprints')" :subtitle="__('The fields and tabs of each type of content.')">
            <x-slot:actions>
                @if ($groups['collections'])
                    <button type="button" class="btn btn-primary" @click="creating = !creating"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New blueprint') }}</button>
                @endif
            </x-slot:actions>
        </x-crom::page-header>

        <form x-cloak x-show="creating" method="POST" action="{{ route('crom.blueprints.store') }}" class="card mb-6 grid gap-4 p-5 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
            @csrf
            <div>
                <label for="bp-collection" class="label">{{ __('Collection') }}</label>
                <select id="bp-collection" name="collection" class="input mt-1">
                    @foreach ($groups['collections'] as $collection)
                        <option value="{{ $collection['handle'] }}" @selected(old('collection') === $collection['handle'])>{{ $collection['title'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="bp-new-title" class="label">{{ __('Title') }}</label>
                <input id="bp-new-title" name="title" type="text" class="input mt-1" value="{{ old('title') }}" required>
                @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="bp-new-handle" class="label">{{ __('Handle') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                <input id="bp-new-handle" name="handle" type="text" class="input mt-1 font-mono" value="{{ old('handle') }}" placeholder="article">
                @error('handle') <p class="error mt-1">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primary">{{ __('Create') }}</button>
        </form>

        <div class="space-y-6">
            <section>
                <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Collections') }}</h2>
                <div class="card divide-y divide-zinc-100">
                    @forelse ($groups['collections'] as $collection)
                        @foreach ($collection['blueprints'] as $blueprint)
                            <a href="{{ $blueprint['url'] }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-zinc-50">
                                <x-crom::icon name="blueprint" class="h-5 w-5 text-zinc-400" />
                                <span class="flex-1">
                                    <span class="font-medium">{{ $blueprint['title'] }}</span>
                                    <span class="ml-2 text-sm text-zinc-500">{{ $collection['title'] }}</span>
                                </span>
                                <span class="font-mono text-xs text-zinc-400">{{ $blueprint['handle'] }}</span>
                                <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                            </a>
                        @endforeach
                    @empty
                        <p class="px-5 py-4 text-sm text-zinc-500">{{ __('No collections yet.') }}</p>
                    @endforelse
                </div>
            </section>

            @if ($groups['taxonomies'])
                <section>
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Taxonomies') }}</h2>
                    <div class="card divide-y divide-zinc-100">
                        @foreach ($groups['taxonomies'] as $taxonomy)
                            <a href="{{ $taxonomy['url'] }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-zinc-50">
                                <x-crom::icon name="tag" class="h-5 w-5 text-zinc-400" />
                                <span class="flex-1 font-medium">{{ $taxonomy['title'] }}</span>
                                <span class="font-mono text-xs text-zinc-400">{{ $taxonomy['handle'] }}</span>
                                <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section>
                <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Globals') }}</h2>
                <div class="card divide-y divide-zinc-100">
                    @foreach ($groups['globals'] as $global)
                        <a href="{{ $global['url'] }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-zinc-50">
                            <x-crom::icon name="globe" class="h-5 w-5 text-zinc-400" />
                            <span class="flex-1 font-medium">{{ $global['title'] }}</span>
                            <span class="font-mono text-xs text-zinc-400">{{ $global['handle'] }}</span>
                            <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                        </a>
                    @endforeach
                </div>
            </section>

            @if ($groups['forms'])
                <section>
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Forms') }}</h2>
                    <div class="card divide-y divide-zinc-100">
                        @foreach ($groups['forms'] as $form)
                            <a href="{{ $form['url'] }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-zinc-50">
                                <x-crom::icon name="form" class="h-5 w-5 text-zinc-400" />
                                <span class="flex-1 font-medium">{{ $form['title'] }}</span>
                                <span class="font-mono text-xs text-zinc-400">{{ $form['handle'] }}</span>
                                <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (! empty($groups['resources']))
                <section>
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Resources') }}</h2>
                    <div class="card divide-y divide-zinc-100">
                        @foreach ($groups['resources'] as $resource)
                            <a href="{{ $resource['url'] }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-zinc-50">
                                <x-crom::icon name="blueprint" class="h-5 w-5 text-zinc-400" />
                                <span class="flex-1 font-medium">{{ $resource['title'] }}</span>
                                <span class="font-mono text-xs text-zinc-400">{{ $resource['handle'] }}</span>
                                <x-crom::icon name="chevron-right" class="h-4 w-4 text-zinc-400" />
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-crom::layout>
