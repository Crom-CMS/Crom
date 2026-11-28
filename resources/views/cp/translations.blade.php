<x-crom::layout :title="__('Translations').' · '.$collection->title()">
    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('Translations') }}</h1>
            <p class="mt-1 text-sm text-zinc-500">{{ $collection->title() }}</p>
        </div>
        <a href="{{ route('crom.collections.show', $collection->handle()) }}" class="btn btn-ghost btn-sm">{{ __('Back') }}</a>
    </div>

    <div class="overflow-x-auto rounded-lg ring-1 ring-zinc-200 dark:ring-zinc-700">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60">
                <tr>
                    <th class="px-4 py-3 font-medium">{{ __('Entry') }}</th>
                    @foreach ($sites as $site)
                        <th class="px-4 py-3 font-medium">{{ $site->name() }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($rows as $row)
                    <tr>
                        <td class="px-4 py-3 font-medium">
                            <a href="{{ route('crom.entries.edit', [$collection->handle(), $row['origin']->id()]) }}" class="text-accent-600 hover:underline">{{ $row['origin']->title() }}</a>
                        </td>
                        @foreach ($sites as $site)
                            @php($cell = $row['cells'][$site->handle()])
                            <td class="px-4 py-3">
                                @if ($cell['entry_id'])
                                    <a href="{{ route('crom.entries.edit', [$collection->handle(), $cell['entry_id']]) }}" class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium
                                        {{ $cell['status'] === 'published' ? 'bg-emerald-50 text-emerald-700' : '' }}
                                        {{ $cell['status'] === 'draft' ? 'bg-amber-50 text-amber-800' : '' }}
                                        {{ $cell['status'] === 'outdated' ? 'bg-orange-50 text-orange-800' : '' }}
                                    ">{{ __($cell['status']) }}</a>
                                @else
                                    <span class="text-xs text-zinc-400">{{ __('missing') }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 1 + $sites->count() }}" class="px-4 py-8 text-center text-zinc-500">{{ __('No entries yet.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-crom::layout>
