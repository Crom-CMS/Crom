<header class="border-b border-zinc-200">
    <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-6 py-5">
        <a href="/" class="text-lg font-semibold tracking-tight text-zinc-900">{{ crom_global('seo', 'site_name') ?: $site->name }}</a>

        <div class="flex flex-wrap items-center gap-6">
            <nav aria-label="Main">
                <ul class="flex flex-wrap gap-6 text-sm">
                    @foreach (crom_nav('main', 1) as $item)
                        <li>
                            <a href="{{ $item->url }}"
                               class="{{ $item->is_active ? 'font-medium text-indigo-600' : 'text-zinc-600 hover:text-zinc-900' }}"
                               @if ($item->is_current) aria-current="page" @endif
                               @if ($item->new_window) target="_blank" rel="noopener" @endif>{{ $item->title }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
            <form action="/search" method="get" role="search" class="flex items-center gap-2">
                <label for="site-search" class="sr-only">Search</label>
                <input id="site-search" type="search" name="q" value="{{ request('q') }}" placeholder="Search…" class="rounded-md border border-zinc-300 px-2.5 py-1.5 text-sm">
                <button type="submit" class="rounded-md bg-zinc-900 px-2.5 py-1.5 text-sm text-white">Search</button>
            </form>
        </div>
    </div>
</header>
