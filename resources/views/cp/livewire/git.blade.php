<div class="space-y-6">
    @if (! $data['available'])
        <div class="card border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
            <p class="font-medium">{{ __('Git is unavailable on this host.') }}</p>
            <p class="mt-1">{{ $data['reason'] }}</p>
            <p class="mt-2 text-xs opacity-80">{{ __('This is common on shared cPanel hosting when proc_open or the git binary is disabled. Content saves still work; enable Git when the host allows it.') }}</p>
        </div>
    @elseif (! $data['enabled'])
        <div class="card border border-zinc-200 bg-zinc-50 p-4 text-sm dark:border-zinc-700 dark:bg-zinc-900">
            <p class="font-medium">{{ __('Git integration is turned off.') }}</p>
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $data['reason'] }}</p>
        </div>
    @endif

    @if ($data['database_handles'] !== [])
        <div class="card border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
            <p class="font-medium">{{ __('Database-stored content is not tracked by Git.') }}</p>
            <p class="mt-1">{{ __('These repositories use the database driver: :list. Switch them to the files driver, or use the export commands (`crom:export-to-files`) so content lands under tracked paths.', ['list' => implode(', ', $data['database_handles'])]) }}</p>
        </div>
    @endif

    @if ($data['alert'] ?? null)
        <div @class([
            'card border p-4 text-sm',
            'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100' => ($data['alert']['level'] ?? '') === 'error',
            'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100' => ($data['alert']['level'] ?? '') === 'warning',
        ])>
            <p class="font-medium">{{ ucfirst($data['alert']['level'] ?? 'notice') }}</p>
            <p class="mt-1 whitespace-pre-wrap">{{ $data['alert']['message'] ?? '' }}</p>
            <p class="mt-1 text-xs opacity-70">{{ $data['alert']['at'] ?? '' }}</p>
        </div>
    @endif

    @if ($data['available'] && $data['enabled'])
        <div class="card p-5">
            <div class="flex flex-wrap items-center gap-4 text-sm">
                <div>
                    <span class="text-zinc-500">{{ __('Branch') }}</span>
                    <span class="ml-2 font-mono font-medium">{{ $data['branch'] ?? '—' }}</span>
                </div>
                <div>
                    <span class="text-zinc-500">{{ __('Ahead') }}</span>
                    <span class="ml-2 font-medium">{{ $data['ahead'] }}</span>
                </div>
                <div>
                    <span class="text-zinc-500">{{ __('Behind') }}</span>
                    <span class="ml-2 font-medium">{{ $data['behind'] }}</span>
                </div>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
                <button type="button" class="btn" wire:click="push" wire:loading.attr="disabled">{{ __('Push') }}</button>
                <button type="button" class="btn" wire:click="pullRemote" wire:loading.attr="disabled">{{ __('Pull') }}</button>
            </div>
        </div>

        <div class="card p-5 space-y-4">
            <h2 class="text-sm font-semibold">{{ __('Changed files') }}</h2>
            @if ($data['dirty'] === [])
                <p class="text-sm text-zinc-500">{{ __('Working tree is clean under tracked paths.') }}</p>
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800 text-sm font-mono">
                    @foreach ($data['dirty'] as $row)
                        <li class="flex gap-3 py-1.5">
                            <span class="w-8 shrink-0 text-zinc-500">{{ $row['status'] }}</span>
                            <span>{{ $row['path'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div>
                <label class="label" for="git-message">{{ __('Commit message') }}</label>
                <input id="git-message" type="text" class="input" wire:model="message" placeholder="{{ __('Leave empty for the default template') }}">
            </div>
            <button type="button" class="btn btn-primary" wire:click="commitNow" wire:loading.attr="disabled">{{ __('Commit now') }}</button>
        </div>

        <div class="card p-5 space-y-3">
            <h2 class="text-sm font-semibold">{{ __('Recent commits') }}</h2>
            @if ($data['commits'] === [])
                <p class="text-sm text-zinc-500">{{ __('No commits yet.') }}</p>
            @else
                <ul class="space-y-2 text-sm">
                    @foreach ($data['commits'] as $commit)
                        <li class="flex flex-wrap gap-x-3 gap-y-1">
                            <span class="font-mono text-zinc-500">{{ $commit['short'] }}</span>
                            <span class="font-medium">{{ $commit['message'] }}</span>
                            <span class="text-zinc-500">{{ $commit['author'] }}</span>
                            <span class="text-xs text-zinc-400">{{ $commit['date'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="card p-5 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold">{{ __('Error log') }}</h2>
            @if ($data['log'] !== [])
                <button type="button" class="btn btn-sm" wire:click="clearLog">{{ __('Clear') }}</button>
            @endif
        </div>
        @if ($data['log'] === [])
            <p class="text-sm text-zinc-500">{{ __('No Git errors logged.') }}</p>
        @else
            <ul class="space-y-2 text-sm">
                @foreach ($data['log'] as $row)
                    <li class="border-b border-zinc-100 pb-2 dark:border-zinc-800">
                        <span @class([
                            'font-medium',
                            'text-red-700 dark:text-red-300' => ($row['level'] ?? '') === 'error',
                            'text-amber-700 dark:text-amber-300' => ($row['level'] ?? '') === 'warning',
                        ])>{{ strtoupper($row['level'] ?? '') }}</span>
                        <span class="ml-2">{{ $row['message'] ?? '' }}</span>
                        <div class="text-xs text-zinc-400">{{ $row['at'] ?? '' }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
