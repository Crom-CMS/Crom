<footer class="border-t border-zinc-200">
    <div class="mx-auto flex max-w-5xl flex-wrap justify-between gap-4 px-6 py-8 text-sm text-zinc-500">
        <p>&copy; {{ now()->format('Y') }} {{ crom_global('seo', 'site_name') ?: $site->name }}</p>
        @if ($footer = crom_global('settings', 'footer_text'))
            <p>{{ $footer }}</p>
        @endif
    </div>
</footer>
