@php
    $payload = [
        'siteOptions' => $siteOptions,
        'issues' => $issues,
        'ignoredIssues' => $ignoredIssues,
        'scores' => $report['scores'] ?? [],
        'status' => $report['status'] ?? 'idle',
        'emptyLabel' => ($report['status'] ?? '') === 'done' ? __('No open issues.') : __('Run a scan to see results.'),
    ];
@endphp
<div class="space-y-6"
     x-data='{{ json_encode($payload, JSON_HEX_APOS | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}'
     @if (($report['status'] ?? '') === 'running')
         wire:poll.2s="continueScan"
     @endif
>
    <div class="card p-5">
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="seo-health-site" class="label">{{ __('Site') }}</label>
                <select id="seo-health-site" wire:model="site" class="input w-auto" @disabled(($report['status'] ?? '') === 'running')">
                    <template x-for="s in siteOptions" :key="s.handle">
                        <option :value="s.handle" x-text="s.name"></option>
                    </template>
                </select>
            </div>
            <button type="button" class="btn btn-primary" wire:click="startScan" wire:loading.attr="disabled">
                {{ ($report['status'] ?? '') === 'running' ? __('Scanning…') : __('Run scan') }}
            </button>
            @if (! $cronDetected)
                <p class="text-sm text-amber-700">{{ __('Nightly scans need cron. Add Laravel\'s schedule:run to crontab, or run scans manually here.') }}</p>
            @endif
        </div>

        <div class="mt-4">
            <div class="mb-1 flex justify-between text-sm text-zinc-500">
                <span>{{ __('Progress') }}</span>
                <span>{{ $progress }}% · {{ $report['cursor'] ?? 0 }}/{{ $report['total'] ?? 0 }}</span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100">
                <div class="h-full bg-accent-600 transition-all" style="width: {{ $progress }}%"></div>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-4 text-sm" x-show="Object.keys(scores).length">
            <template x-for="(score, handle) in scores" :key="handle">
                <div>
                    <span class="text-zinc-500" x-text="handle"></span>
                    <span class="ml-1 font-semibold" x-text="score + '/100'"></span>
                </div>
            </template>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">
            {{ __('Issues') }} (<span x-text="issues.length"></span>)
        </div>
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            <li x-show="issues.length === 0" class="px-5 py-8 text-center text-sm text-zinc-500" x-text="emptyLabel"></li>
            <template x-for="issue in issues" :key="issue.id">
                <li class="flex flex-wrap items-start gap-3 px-5 py-3 text-sm">
                    <span class="mt-0.5 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase"
                          :class="{
                            'bg-red-50 text-red-700': issue.severity === 'error',
                            'bg-amber-50 text-amber-700': issue.severity === 'warning',
                            'bg-zinc-100 text-zinc-600': issue.severity === 'info'
                          }"
                          x-text="issue.severity"></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-medium" x-text="issue.title"></div>
                        <p class="text-zinc-500" x-text="issue.message"></p>
                        <div class="mt-1 flex flex-wrap gap-3 text-xs">
                            <a x-show="issue.edit_url" :href="issue.edit_url" class="text-accent-700 hover:underline">{{ __('Edit') }}</a>
                            <a x-show="issue.url" :href="issue.url" target="_blank" rel="noopener" class="text-zinc-500 hover:underline">{{ __('View') }}</a>
                            <button type="button" class="text-zinc-400 hover:text-zinc-700" @click="$wire.ignoreIssue(issue.id)">{{ __('Ignore') }}</button>
                        </div>
                    </div>
                </li>
            </template>
        </ul>
    </div>

    <div class="card overflow-hidden" x-show="ignoredIssues.length">
        <div class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold dark:border-zinc-800">{{ __('Ignored') }}</div>
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            <template x-for="issue in ignoredIssues" :key="issue.id">
                <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                    <span class="text-zinc-500" x-text="issue.title + ' — ' + issue.message"></span>
                    <button type="button" class="btn btn-ghost btn-sm" @click="$wire.unignoreIssue(issue.id)">{{ __('Restore') }}</button>
                </li>
            </template>
        </ul>
    </div>
</div>
