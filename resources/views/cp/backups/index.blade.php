<x-crom::layout :title="__('Backups')">
    <x-crom::page-header :title="__('Backups')" :subtitle="__('Stored outside the public web root. Schedule via Laravel’s scheduler or back up now.')">
        <x-slot:actions>
            <form method="POST" action="{{ route('crom.backups.store') }}">@csrf<button class="btn" @disabled(! $zipAvailable)>{{ __('Back up now') }}</button></form>
        </x-slot:actions>
    </x-crom::page-header>

    @unless ($zipAvailable)
        <div class="mb-4 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm">{{ $zipMessage }}</div>
    @endunless

    <div class="card mb-4 space-y-1 p-4 text-sm text-zinc-600">
        <p>{{ __('Path') }}: <code>{{ $config['path'] }}</code></p>
        <p>{{ __('Retention') }}: {{ $config['retention'] }} · {{ __('Schedule') }}: {{ $config['schedule'] }} · {{ __('Assets') }}: {{ $config['include_assets'] ? __('included') : __('excluded') }}</p>
        <p>{{ __('Configure in Settings → Advanced or config/crom.php (crom.backups).') }}</p>
        <p class="text-amber-800">{{ __('Backups may include user password hashes and other sensitive content. Store and share them like secrets.') }}</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="card overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left"><tr>
                <th class="px-4 py-2">{{ __('File') }}</th>
                <th class="px-4 py-2">{{ __('Size') }}</th>
                <th class="px-4 py-2">{{ __('Modified') }}</th>
                <th class="px-4 py-2"></th>
            </tr></thead>
            <tbody>
            @forelse ($backups as $backup)
                <tr class="border-t border-zinc-100">
                    <td class="px-4 py-2 font-medium">{{ $backup['name'] }}</td>
                    <td class="px-4 py-2">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
                    <td class="px-4 py-2">{{ date('Y-m-d H:i', $backup['modified']) }}</td>
                    <td class="px-4 py-2 text-right space-x-2">
                        <a class="link" href="{{ route('crom.backups.download', $backup['name']) }}">{{ __('Download') }}</a>
                        <form class="inline" method="POST" action="{{ route('crom.backups.destroy', $backup['name']) }}" onsubmit="return confirm(@json(__('Delete this backup?')))">@csrf @method('DELETE')<button class="link text-red-700">{{ __('Delete') }}</button></form>
                        <form class="inline" method="POST" action="{{ route('crom.backups.restore', $backup['name']) }}" onsubmit="return confirm(@json(__('Restore this backup? A safety backup will be created first.')))">@csrf<input type="hidden" name="confirm" value="RESTORE"><button class="link">{{ __('Restore') }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-zinc-500">{{ __('No backups yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-crom::layout>
