@props(['title' => null])
@php
    $user = auth('crom')->user();
    $can = fn (string $ability) => $user?->can($ability);
    $prefs = $user?->id() ? app(\Crom\Cp\UserPreferences::class)->get($user->id()) : ['theme' => 'system'];
    $collections = app(\Crom\Contracts\CollectionRepository::class)->all()
        ->filter(fn ($collection) => $can('collections.'.$collection->handle().'.view'));
    $cromResources = app(\Crom\Resources\ResourceManager::class)->all()
        ->filter(fn ($resource) => $can('resources.'.$resource->handle().'.view'));
    $cpAppearance = app(\Crom\Settings\Settings::class)->bag('cp');
    $cpName = (string) ($cpAppearance['name'] ?? 'Crom');
    $siteName = app(\Crom\Settings\Settings::class)->siteName();
    $cpLogo = $cpAppearance['logo'] ?? null;
    $cpLogoUrl = is_string($cpLogo) && $cpLogo !== '' ? app(\Crom\Contracts\AssetRepository::class)->find($cpLogo)?->url() : null;
    $hideBranding = (bool) ($cpAppearance['hide_branding'] ?? false);
    $accent = (string) ($cpAppearance['accent'] ?? '');
    $canSettings = $user?->isSuper() || $can('settings') || collect(['sites','email','maintenance','cp'])->contains(fn ($t) => $can('settings.'.$t.'.edit'));
    $nav = array_filter(array_map(fn (array $items) => array_values(array_filter($items, function (array $item) use ($can) {
        if (isset($item['show'])) {
            return (bool) $item['show'];
        }

        return ! isset($item['can']) || $can($item['can']);
    })), [
        '' => [
            ['route' => 'crom.dashboard', 'match' => 'crom.dashboard', 'icon' => 'home', 'label' => __('Dashboard')],
        ],
        __('Content') => [
            ['route' => 'crom.collections.index', 'match' => 'crom.collections.*|crom.entries.*', 'icon' => 'collection', 'label' => __('Collections'), 'can' => 'cp'],
            ['route' => 'crom.taxonomies.index', 'match' => 'crom.taxonomies.*|crom.terms.*', 'icon' => 'tag', 'label' => __('Taxonomies'), 'can' => 'taxonomies'],
            ['route' => 'crom.navigation.index', 'match' => 'crom.navigation.*', 'icon' => 'navigation', 'label' => __('Navigation'), 'can' => 'navigation'],
            ['route' => 'crom.globals.index', 'match' => 'crom.globals.*', 'icon' => 'globe', 'label' => __('Globals'), 'can' => 'globals'],
            ['route' => 'crom.assets.index', 'match' => 'crom.assets.*', 'icon' => 'image', 'label' => __('Assets'), 'can' => 'assets'],
        ],
        __('Resources') => $cromResources->map(fn ($resource) => [
            'route' => 'crom.resources.show',
            'params' => [$resource->handle()],
            'match' => 'crom.resources.*',
            'icon' => 'collection',
            'label' => $resource->title(),
            'can' => 'resources.'.$resource->handle().'.view',
            'resource' => $resource->handle(),
        ])->values()->all(),
        __('Fields') => [
            ['route' => 'crom.blueprints.index', 'match' => 'crom.blueprints.*', 'icon' => 'blueprint', 'label' => __('Blueprints'), 'can' => 'blueprints'],
            ['route' => 'crom.fieldsets.index', 'match' => 'crom.fieldsets.*', 'icon' => 'stack', 'label' => __('Fieldsets'), 'can' => 'fieldsets'],
        ],
        __('Tools') => [
            ['route' => 'crom.forms.index', 'match' => 'crom.forms.*', 'icon' => 'form', 'label' => __('Forms'), 'can' => 'forms'],
            ['route' => 'crom.redirects.index', 'match' => 'crom.redirects.*', 'icon' => 'globe', 'label' => __('Redirects'), 'can' => 'seo'],
            ['route' => 'crom.seo-health', 'match' => 'crom.seo-health', 'icon' => 'spark', 'label' => __('SEO health'), 'can' => 'seo.health.view'],
            ['route' => 'crom.git', 'match' => 'crom.git', 'icon' => 'stack', 'label' => __('Git'), 'can' => 'git.view'],
            ['route' => 'crom.addons.index', 'match' => 'crom.addons.*', 'icon' => 'puzzle', 'label' => __('Add-ons'), 'can' => 'addons.view'],
            ['route' => 'crom.import.index', 'match' => 'crom.import.*', 'icon' => 'stack', 'label' => __('Import'), 'can' => 'import'],
            ['route' => 'crom.backups.index', 'match' => 'crom.backups.*', 'icon' => 'stack', 'label' => __('Backups'), 'can' => 'backups'],
            ['route' => 'crom.health', 'match' => 'crom.health', 'icon' => 'spark', 'label' => __('Health'), 'can' => 'health.view'],
            ['route' => 'crom.utilities.index', 'match' => 'crom.utilities.*', 'icon' => 'wrench', 'label' => __('Utilities'), 'can' => 'utilities'],
            ['route' => 'crom.graphiql', 'match' => 'crom.graphiql', 'icon' => 'blueprint', 'label' => __('GraphiQL'), 'can' => 'utilities', 'show' => (bool) config('crom.graphql.enabled')],
            ['route' => 'crom.settings.index', 'match' => 'crom.settings.*', 'icon' => 'wrench', 'label' => __('Settings'), 'show' => (bool) $canSettings],
        ],
        __('Users') => [
            ['route' => 'crom.users.index', 'match' => 'crom.users.*', 'icon' => 'users', 'label' => __('Users'), 'can' => 'users'],
            ['route' => 'crom.api-tokens.index', 'match' => 'crom.api-tokens.*', 'icon' => 'wrench', 'label' => __('API tokens'), 'can' => 'users'],
            ['route' => 'crom.groups.index', 'match' => 'crom.groups.*', 'icon' => 'users', 'label' => __('Groups'), 'can' => 'groups'],
            ['route' => 'crom.permissions.index', 'match' => 'crom.permissions.*', 'icon' => 'list', 'label' => __('Permissions'), 'show' => $can('groups') || $can('users')],
        ],
    ]), fn (array $items) => $items !== []);
    foreach (app(\Crom\Addon\AddonManager::class)->navItems() as $addonItem) {
        $section = $addonItem['section'] ?? __('Tools');
        $nav[$section] = $nav[$section] ?? [];
        if (! isset($addonItem['can']) || $can($addonItem['can'])) {
            $nav[$section][] = $addonItem;
        }
    }
    $addonAssets = app(\Crom\Addon\AddonManager::class)->assets();
    $currentCollection = request()->route('collection');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full" data-theme="{{ $prefs['theme'] ?? 'system' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ $siteName }}</title>
    @if ($accent !== '')
        <style>:root { --color-accent-600: {{ $accent }}; --color-accent-700: {{ $accent }}; --color-accent-300: {{ $accent }}; }</style>
    @endif
    <script>
        (function () {
            var theme = document.documentElement.getAttribute('data-theme') || 'system';
            var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>
    <link rel="stylesheet" href="{{ \Crom\Cp\CpAssets::url('crom.css') }}">
    @foreach ($addonAssets as $addonHandle => $assetBag)
        @foreach ($assetBag['stylesheets'] ?? [] as $stylesheet)
            <link rel="stylesheet" href="{{ route('crom.addon.asset', [$addonHandle, $stylesheet]) }}">
        @endforeach
    @endforeach
    @livewireStyles
</head>
<body class="h-full bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100"
      x-data="cromShell({
          searchUrl: @js(route('crom.search')),
          preferencesUrl: @js(route('crom.preferences')),
          theme: @js($prefs['theme'] ?? 'system'),
          go: {
              d: @js(route('crom.dashboard')),
              c: @js(route('crom.collections.index')),
              a: @js(route('crom.assets.index')),
          },
      })"
      @keydown.window="onKey($event)">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 btn btn-secondary">{{ __('Skip to content') }}</a>

<div @keydown.escape.window="nav = false; searchOpen = false; helpOpen = false" class="min-h-full">
    <div x-cloak x-show="nav" x-transition.opacity class="fixed inset-0 z-30 bg-zinc-900/40 lg:hidden" @click="nav = false"></div>

    <aside :class="nav ? 'translate-x-0' : '-translate-x-full'"
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-zinc-200 bg-white transition-transform dark:border-zinc-800 dark:bg-zinc-900 lg:translate-x-0"
           aria-label="{{ __('Main navigation') }}">
        <div class="flex h-14 items-center gap-2 border-b border-zinc-200 px-5 dark:border-zinc-800">
            @if ($cpLogoUrl)
                <img src="{{ $cpLogoUrl }}" alt="" class="h-7 w-auto max-w-[8rem] object-contain">
            @else
                <span class="grid h-7 w-7 place-items-center rounded-md bg-accent-600 text-sm font-bold text-white">{{ mb_substr($cpName, 0, 1) }}</span>
            @endif
            <span class="font-semibold tracking-tight">{{ $cpName }}</span>
        </div>
        <nav class="flex-1 space-y-1 overflow-y-auto p-3">
            @foreach ($nav as $section => $items)
            @if ($section !== '')
                <h2 class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-zinc-400">{{ $section }}</h2>
            @endif
            @foreach ($items as $item)
                @php
                    $active = request()->routeIs(...explode('|', $item['match']));
                    if (! empty($item['resource'])) {
                        $active = $active && request()->route('resource') === $item['resource'];
                    }
                    if (! empty($item['route']) && ! \Illuminate\Support\Facades\Route::has($item['route'])) {
                        continue;
                    }
                    $href = route($item['route'], $item['params'] ?? []);
                @endphp
                <a href="{{ $href }}" @class(['nav-link', 'nav-link-active' => $active]) @if($active) aria-current="page" @endif>
                    <x-crom::icon :name="$item['icon']" />
                    <span>{{ $item['label'] }}</span>
                </a>
                @if ($item['route'] === 'crom.collections.index' && $collections->isNotEmpty())
                    <div class="ml-8 space-y-0.5 pb-1">
                        @foreach ($collections as $collection)
                            <a href="{{ route('crom.collections.show', $collection->handle()) }}"
                               @class(['block rounded-md px-2 py-1 text-sm', 'font-medium text-accent-700 dark:text-accent-300' => $currentCollection === $collection->handle(), 'text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' => $currentCollection !== $collection->handle()])>
                                {{ $collection->title() }}
                            </a>
                        @endforeach
                    </div>
                @endif
            @endforeach
            @endforeach
        </nav>
        @unless ($hideBranding)
            <div class="border-t border-zinc-200 p-3 text-xs text-zinc-400 dark:border-zinc-800">Crom {{ \Crom\Crom::VERSION }}</div>
        @endunless
    </aside>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-zinc-200 bg-white/90 px-4 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90 sm:px-6">
            <button type="button" class="btn-ghost -ml-2 rounded-md p-2 lg:hidden" @click="nav = true" aria-label="{{ __('Open navigation') }}">
                <x-crom::icon name="menu" />
            </button>
            <button type="button" class="input mr-auto flex max-w-md flex-1 items-center gap-2 text-left text-zinc-500" @click="openSearch()" aria-label="{{ __('Search') }}">
                <x-crom::icon name="search" class="h-4 w-4" />
                <span class="flex-1 truncate text-sm">{{ __('Search…') }}</span>
                <kbd class="hidden rounded border border-zinc-200 px-1.5 py-0.5 font-mono text-[10px] text-zinc-400 dark:border-zinc-700 sm:inline">⌘K</kbd>
            </button>
            @php($cromSites = app(\Crom\Sites\Sites::class))
            @if ($cromSites->enabled())
                <form method="POST" action="{{ route('crom.site') }}" class="hidden sm:block" onchange="this.submit()">
                    @csrf
                    <select name="site" class="input py-1 text-sm" aria-label="{{ __('Site') }}">
                        @foreach ($cromSites->all() as $siteOption)
                            @if (! $user || $user->isSuper() || $user->can('sites') || $user->can('sites.'.$siteOption->handle().'.access'))
                                <option value="{{ $siteOption->handle() }}" @selected($cromSites->current()->handle() === $siteOption->handle())>{{ $siteOption->name() }}</option>
                            @endif
                        @endforeach
                    </select>
                </form>
            @endif
            @unless ($user)
                <button type="button" class="btn btn-ghost btn-sm" @click="cycleTheme()" :aria-label="themeLabel()">
                    <x-crom::icon name="spark" class="h-4 w-4" />
                </button>
            @endunless
            @unless ($user)
                <button type="button" class="btn btn-ghost btn-sm" @click="helpOpen = true" aria-label="{{ __('Keyboard shortcuts') }}">?</button>
            @endunless
            <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">
                <x-crom::icon name="external" class="h-4 w-4" /> <span class="hidden sm:inline">{{ __('View site') }}</span>
            </a>
            @if ($user)
                <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="grid h-8 w-8 place-items-center rounded-full bg-zinc-800 text-xs font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 focus-visible:ring-offset-2" aria-label="{{ __('Account menu') }}">
                        {{ $user->initials() }}
                    </button>
                    <div x-cloak x-show="open" x-transition class="absolute right-0 mt-2 w-56 rounded-lg bg-white p-1 shadow-lg ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                        <div class="px-3 py-2 text-sm">
                            <div class="font-medium">{{ $user->name() }}</div>
                            <div class="truncate text-zinc-500">{{ $user->email() }}</div>
                        </div>
                        <a href="{{ route('crom.users.edit', $user->id()) }}" class="menu-item"><x-crom::icon name="pencil" class="h-4 w-4" /> {{ __('Edit profile') }}</a>
                        <button type="button" class="menu-item w-full" @click="cycleTheme()">
                            <x-crom::icon name="spark" class="h-4 w-4" />
                            <span class="flex-1 text-left">{{ __('Theme') }}</span>
                            <span class="text-xs text-zinc-500" x-text="themeLabel()"></span>
                        </button>
                        <button type="button" class="menu-item w-full" @click="open = false; helpOpen = true">
                            <x-crom::icon name="keyboard" class="h-4 w-4" />
                            <span class="flex-1 text-left">{{ __('Keyboard shortcuts') }}</span>
                            <kbd class="rounded border border-zinc-200 px-1.5 py-0.5 font-mono text-[10px] text-zinc-400 dark:border-zinc-700">?</kbd>
                        </button>
                        <form method="POST" action="{{ route('crom.logout') }}">
                            @csrf
                            <button type="submit" class="menu-item w-full"><x-crom::icon name="logout" class="h-4 w-4" /> {{ __('Log out') }}</button>
                        </form>
                    </div>
                </div>
            @endif
        </header>

        <main id="main" class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:py-8">
            @if ($errors->has('user'))
                <div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200 dark:bg-red-950 dark:text-red-200 dark:ring-red-900" role="alert">{{ $errors->first('user') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Global search palette --}}
<div x-cloak x-show="searchOpen" class="fixed inset-0 z-50 flex items-start justify-center bg-zinc-900/50 p-4 pt-[12vh]" @click.self="searchOpen = false">
    <div class="card w-full max-w-xl overflow-hidden shadow-2xl" @click.stop role="dialog" aria-modal="true" aria-label="{{ __('Search') }}">
        <div class="flex items-center gap-2 border-b border-zinc-200 px-3 dark:border-zinc-800">
            <x-crom::icon name="search" class="h-4 w-4 text-zinc-400" />
            <input x-ref="searchInput" type="search" class="w-full border-0 bg-transparent py-3 text-sm focus:outline-none focus:ring-0"
                   placeholder="{{ __('Search entries, collections, tools…') }}"
                   x-model="query" @input.debounce.200ms="runSearch()" @keydown.down.prevent="highlight(1)" @keydown.up.prevent="highlight(-1)" @keydown.enter.prevent="goResult()">
            <kbd class="rounded border border-zinc-200 px-1.5 py-0.5 font-mono text-[10px] text-zinc-400 dark:border-zinc-700">esc</kbd>
        </div>
        <ul class="max-h-80 overflow-y-auto p-1" role="listbox">
            <template x-for="(item, index) in results" :key="item.url + index">
                <li>
                    <a :href="item.url" class="flex items-start gap-3 rounded-md px-3 py-2 text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800"
                       :class="index === active && 'bg-accent-50 dark:bg-accent-950/40'" role="option" @mouseenter="active = index">
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium" x-text="item.title"></span>
                            <span class="block text-xs text-zinc-500" x-text="item.subtitle"></span>
                        </span>
                        <span class="text-[10px] uppercase tracking-wide text-zinc-400" x-text="item.type"></span>
                    </a>
                </li>
            </template>
            <li x-show="!results.length && query" class="px-3 py-6 text-center text-sm text-zinc-500">{{ __('No results.') }}</li>
            <li x-show="!results.length && !query" class="px-3 py-6 text-center text-sm text-zinc-500">{{ __('Type to search, or browse pages below.') }}</li>
        </ul>
    </div>
</div>

{{-- Shortcuts help --}}
<div x-cloak x-show="helpOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-900/50 p-4" @click.self="helpOpen = false">
    <div class="card w-full max-w-md p-5 shadow-2xl" role="dialog" aria-modal="true" aria-label="{{ __('Keyboard shortcuts') }}">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-sm font-semibold">{{ __('Keyboard shortcuts') }}</h2>
            <button type="button" class="icon-btn" @click="helpOpen = false" aria-label="{{ __('Close') }}">&times;</button>
        </div>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Search') }}</dt><dd><kbd class="kbd">⌘K</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Save entry') }}</dt><dd><kbd class="kbd">⌘S</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Live preview') }}</dt><dd><kbd class="kbd">⌘⇧P</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Dashboard') }}</dt><dd><kbd class="kbd">G</kbd> then <kbd class="kbd">D</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Collections') }}</dt><dd><kbd class="kbd">G</kbd> then <kbd class="kbd">C</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Assets') }}</dt><dd><kbd class="kbd">G</kbd> then <kbd class="kbd">A</kbd></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('This help') }}</dt><dd><kbd class="kbd">?</kbd></dd></div>
        </dl>
    </div>
</div>

<div x-data="cromToasts(@js(session('crom.status')))" @crom-toast.window="push($event.detail)"
     class="pointer-events-none fixed bottom-4 right-4 z-50 flex w-80 flex-col gap-2" aria-live="polite">
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition class="pointer-events-auto flex items-start gap-2 rounded-lg px-4 py-3 text-sm shadow-lg ring-1"
             :class="toast.type === 'error' ? 'bg-red-50 text-red-800 ring-red-200 dark:bg-red-950 dark:text-red-100 dark:ring-red-900' : 'bg-zinc-900 text-white ring-zinc-900'">
            <span class="flex-1" x-text="toast.message"></span>
            <button type="button" class="opacity-70 hover:opacity-100" @click="dismiss(toast.id)" aria-label="{{ __('Dismiss') }}">&times;</button>
        </div>
    </template>
</div>

<script src="{{ \Crom\Cp\CpAssets::url('crom.js') }}"></script>
@foreach ($addonAssets as $addonHandle => $assetBag)
    @foreach ($assetBag['scripts'] ?? [] as $script)
        <script src="{{ route('crom.addon.asset', [$addonHandle, $script]) }}" defer></script>
    @endforeach
@endforeach
@stack('scripts')
@livewireScripts
</body>
</html>
