<x-crom::layout :title="__('Settings')">
    <x-crom::page-header :title="__('Settings')" :subtitle="__('Site-wide configuration.')" />
    @include('crom::cp.settings.partials.tabs')

    <form method="POST" action="{{ route('crom.settings.update', 'advanced') }}" class="card max-w-xl space-y-5 p-5">
        @csrf
        @method('PUT')
        <p class="text-sm text-zinc-600">{{ __('Runtime overrides. Values set in .env win and stay locked.') }}</p>

        <div>
            <label class="label" for="static_caching">{{ __('Static caching strategy') }}</label>
            <select id="static_caching" name="static_caching" class="input" @disabled($locks['static_caching'] ?? false)>
                <option value="" @selected(($advanced['static_caching'] ?? null) === null || ($advanced['static_caching'] ?? '') === '')>{{ __('Off') }}</option>
                <option value="app" @selected(($advanced['static_caching'] ?? null) === 'app')>app</option>
                <option value="file" @selected(($advanced['static_caching'] ?? null) === 'file')>file</option>
            </select>
            @if ($locks['static_caching'] ?? false)
                <p class="help mt-1">{{ __('Locked by CROM_STATIC_CACHE in .env.') }}</p>
            @endif
        </div>

        @foreach ([
            'api' => [__('REST API'), 'CROM_API'],
            'graphql' => [__('GraphQL API'), 'CROM_GRAPHQL'],
            'revisions' => [__('Revisions'), 'CROM_REVISIONS'],
            'search_auto_update' => [__('Search auto-update'), 'CROM_SEARCH_AUTO_UPDATE'],
        ] as $key => [$label, $env])
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="{{ $key }}" value="1" class="checkbox mt-0.5"
                       @checked(old($key, $advanced[$key] ?? false))
                       @disabled($locks[$key] ?? false)>
                <span>
                    <span class="font-medium">{{ $label }}</span>
                    @if ($locks[$key] ?? false)
                        <span class="mt-0.5 block text-xs text-zinc-500">{{ __('Locked by :env in .env.', ['env' => $env]) }}</span>
                    @endif
                </span>
            </label>
        @endforeach

        <hr class="border-zinc-200 dark:border-zinc-700">
        <h3 class="text-sm font-semibold">{{ __('Git') }}</h3>
        <p class="text-sm text-zinc-600">{{ __('Optional. Commits run after the response and never block saves. Revisions stay separate.') }}</p>

        @foreach ([
            'git' => [__('Enable Git integration'), 'CROM_GIT'],
            'git_auto_commit' => [__('Auto-commit on save'), 'CROM_GIT_AUTO_COMMIT'],
            'git_auto_push' => [__('Auto-push after commit'), 'CROM_GIT_AUTO_PUSH'],
            'git_use_cp_user' => [__('Use CP user as commit author'), null],
        ] as $key => [$label, $env])
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="{{ $key }}" value="1" class="checkbox mt-0.5"
                       @checked(old($key, $advanced[$key] ?? ($key === 'git_auto_commit' || $key === 'git_use_cp_user')))
                       @disabled($env && ($locks[$key] ?? false))>
                <span>
                    <span class="font-medium">{{ $label }}</span>
                    @if ($env && ($locks[$key] ?? false))
                        <span class="mt-0.5 block text-xs text-zinc-500">{{ __('Locked by :env in .env.', ['env' => $env]) }}</span>
                    @endif
                </span>
            </label>
        @endforeach

        <div>
            <label class="label" for="git_remote">{{ __('Remote') }}</label>
            <input id="git_remote" type="text" name="git_remote" class="input" value="{{ old('git_remote', $advanced['git_remote'] ?? 'origin') }}" @disabled($locks['git_remote'] ?? false)>
            @if ($locks['git_remote'] ?? false)
                <p class="help mt-1">{{ __('Locked by CROM_GIT_REMOTE in .env.') }}</p>
            @endif
        </div>
        <div>
            <label class="label" for="git_branch">{{ __('Branch') }}</label>
            <input id="git_branch" type="text" name="git_branch" class="input" value="{{ old('git_branch', $advanced['git_branch'] ?? '') }}" placeholder="{{ __('Current branch') }}" @disabled($locks['git_branch'] ?? false)>
            @if ($locks['git_branch'] ?? false)
                <p class="help mt-1">{{ __('Locked by CROM_GIT_BRANCH in .env.') }}</p>
            @endif
        </div>
        <div>
            <label class="label" for="git_content_branch">{{ __('Content branch (optional)') }}</label>
            <input id="git_content_branch" type="text" name="git_content_branch" class="input" value="{{ old('git_content_branch', $advanced['git_content_branch'] ?? '') }}" placeholder="content" @disabled($locks['git_content_branch'] ?? false)>
            <p class="help mt-1">{{ __('When set, pushes content commits to this remote branch (keeps code and content history apart).') }}</p>
            @if ($locks['git_content_branch'] ?? false)
                <p class="help mt-1">{{ __('Locked by CROM_GIT_CONTENT_BRANCH in .env.') }}</p>
            @endif
        </div>
        <div>
            <label class="label" for="git_message">{{ __('Commit message template') }}</label>
            <input id="git_message" type="text" name="git_message" class="input" value="{{ old('git_message', $advanced['git_message'] ?? '{action} {type} "{title}" by {user}') }}">
            <p class="help mt-1">{{ __('Placeholders: {action} {type} {title} {user}') }}</p>
        </div>

        <hr class="border-zinc-200 dark:border-zinc-700">
        <h3 class="text-sm font-semibold">{{ __('Backups') }}</h3>
        <p class="text-sm text-zinc-600">{{ __('Stored under storage/crom/backups by default (outside the web root). Manage files in Tools → Backups.') }}</p>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="backups" value="1" class="checkbox mt-0.5"
                   @checked(old('backups', $advanced['backups'] ?? true))
                   @disabled($locks['backups'] ?? false)>
            <span>
                <span class="font-medium">{{ __('Enable scheduled backups') }}</span>
                @if ($locks['backups'] ?? false)
                    <span class="mt-0.5 block text-xs text-zinc-500">{{ __('Locked by CROM_BACKUPS in .env.') }}</span>
                @endif
            </span>
        </label>
        <div>
            <label class="label" for="backups_schedule">{{ __('Schedule') }}</label>
            <select id="backups_schedule" name="backups_schedule" class="input" @disabled($locks['backups_schedule'] ?? false)>
                @foreach (['daily', 'weekly', 'hourly', 'off'] as $opt)
                    <option value="{{ $opt }}" @selected(old('backups_schedule', $advanced['backups_schedule'] ?? 'daily') === $opt)>{{ $opt }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label" for="backups_retention">{{ __('Retention (count)') }}</label>
            <input id="backups_retention" type="number" min="1" max="100" name="backups_retention" class="input" value="{{ old('backups_retention', $advanced['backups_retention'] ?? 7) }}" @disabled($locks['backups_retention'] ?? false)>
        </div>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="backups_include_assets" value="1" class="checkbox mt-0.5"
                   @checked(old('backups_include_assets', $advanced['backups_include_assets'] ?? true))
                   @disabled($locks['backups_include_assets'] ?? false)>
            <span class="font-medium">{{ __('Include uploaded assets') }}</span>
        </label>

        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
    </form>
</x-crom::layout>
