<x-crom::layout :title="__('Add-ons')">
    <x-crom::page-header :title="__('Add-ons')" :subtitle="__('Installed packages that extend Crom. Disabled add-ons are not booted.')" />

    <div class="card overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900/50">
                <tr>
                    <th class="px-4 py-3 font-medium">{{ __('Name') }}</th>
                    <th class="px-4 py-3 font-medium">{{ __('Version') }}</th>
                    <th class="px-4 py-3 font-medium">{{ __('Status') }}</th>
                    <th class="px-4 py-3 font-medium">{{ __('Registers') }}</th>
                    <th class="px-4 py-3 font-medium"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($addons as $addon)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $addon['name'] }}</div>
                            <div class="text-xs text-zinc-500">{{ $addon['package'] }}@if ($addon['author']) · {{ $addon['author'] }}@endif</div>
                            @if ($addon['description'])
                                <div class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $addon['description'] }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $addon['version'] }}</td>
                        <td class="px-4 py-3">
                            @if (! $addon['compatible'])
                                <span class="badge badge-warning">{{ __('Incompatible') }}</span>
                                <div class="mt-1 text-xs text-amber-700 dark:text-amber-300">{{ __('Requires Crom :c; running :v.', ['c' => $addon['crom'] ?? '*', 'v' => \Crom\Crom::VERSION]) }}</div>
                            @elseif ($addon['boot_error'])
                                <span class="badge badge-danger">{{ __('Boot failed') }}</span>
                                <div class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $addon['boot_error'] }}</div>
                            @elseif (! $addon['enabled'])
                                <span class="badge">{{ __('Disabled') }}</span>
                            @elseif ($addon['booted'])
                                <span class="badge badge-success">{{ __('Active') }}</span>
                            @else
                                <span class="badge">{{ __('Not booted') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-400">
                            @if ($addon['registers'] === [])
                                —
                            @else
                                {{ implode(', ', array_slice($addon['registers'], 0, 8)) }}@if (count($addon['registers']) > 8)…@endif
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if ($canEdit)
                                @if ($addon['enabled'])
                                    <form method="POST" action="{{ route('crom.addons.disable', $addon['handle']) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm">{{ __('Disable') }}</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('crom.addons.enable', $addon['handle']) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Enable') }}</button>
                                    </form>
                                @endif
                                @if ($addon['has_settings'] && $addon['compatible'])
                                    <a href="{{ route('crom.addons.edit', $addon['handle']) }}" class="btn btn-sm">{{ __('Settings') }}</a>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-zinc-500">{{ __('No add-ons discovered. Install a package with extra.crom in composer.json.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-crom::layout>
