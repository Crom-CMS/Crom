@php
    $meta = app(\Crom\Seo\SeoTags::class)->meta();
@endphp
@if ($meta['cookie_consent'])
<div id="crom-cookie-banner" hidden class="fixed inset-x-0 bottom-0 z-50 border-t border-zinc-200 bg-white p-4 shadow-lg">
    <div class="mx-auto flex max-w-5xl flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="space-y-2">
            <p class="text-sm text-zinc-600">{{ $meta['cookie_message'] }}</p>
            <div class="flex flex-wrap gap-4 text-sm text-zinc-700">
                <label class="inline-flex items-center gap-2"><input type="checkbox" checked disabled class="rounded border-zinc-300"> {{ __('Necessary') }}</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" id="crom-cookie-analytics" class="rounded border-zinc-300" checked> {{ __('Analytics') }}</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" id="crom-cookie-marketing" class="rounded border-zinc-300"> {{ __('Marketing') }}</label>
            </div>
        </div>
        <button type="button" id="crom-cookie-accept" class="inline-flex shrink-0 items-center justify-center rounded-md bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-800">{{ __('Save preferences') }}</button>
    </div>
</div>
<script>
(function () {
    const key = 'crom_cookies_v2';
    const banner = document.getElementById('crom-cookie-banner');
    const parse = function () {
        try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; }
    };
    const inject = function (prefs) {
        const run = function (html, category) {
            if (!html || !prefs[category]) return;
            const t = document.createElement('template');
            t.innerHTML = html;
            (category === 'marketing' ? document.body : document.head).append(...t.content.childNodes);
        };
        @if ($meta['tracking_head'])
        if (prefs.analytics) { (function () { const t = document.createElement('template'); t.innerHTML = {!! json_encode($meta['tracking_head']) !!}; document.head.append(...t.content.childNodes); })(); }
        @endif
        @if ($meta['tracking_body'])
        if (prefs.analytics) { (function () { const t = document.createElement('template'); t.innerHTML = {!! json_encode($meta['tracking_body']) !!}; document.body.append(...t.content.childNodes); })(); }
        @endif
        @if (!empty($meta['tracking_marketing_head']))
        if (prefs.marketing) { (function () { const t = document.createElement('template'); t.innerHTML = {!! json_encode($meta['tracking_marketing_head']) !!}; document.head.append(...t.content.childNodes); })(); }
        @endif
        @if (!empty($meta['tracking_marketing_body']))
        if (prefs.marketing) { (function () { const t = document.createElement('template'); t.innerHTML = {!! json_encode($meta['tracking_marketing_body']) !!}; document.body.append(...t.content.childNodes); })(); }
        @endif
    };
    const existing = parse();
    if (existing && existing.necessary) { inject(existing); return; }
    if (banner) banner.hidden = false;
    document.getElementById('crom-cookie-accept')?.addEventListener('click', function () {
        const prefs = {
            necessary: true,
            analytics: !!document.getElementById('crom-cookie-analytics')?.checked,
            marketing: !!document.getElementById('crom-cookie-marketing')?.checked,
        };
        localStorage.setItem(key, JSON.stringify(prefs));
        if (banner) banner.hidden = true;
        inject(prefs);
    });
})();
</script>
@elseif ($meta['tracking_head'] || $meta['tracking_body'] || !empty($meta['tracking_marketing_head']) || !empty($meta['tracking_marketing_body']))
    @if ($meta['tracking_head']) {!! $meta['tracking_head'] !!} @endif
    @if ($meta['tracking_body']) {!! $meta['tracking_body'] !!} @endif
    @if (!empty($meta['tracking_marketing_head'])) {!! $meta['tracking_marketing_head'] !!} @endif
    @if (!empty($meta['tracking_marketing_body'])) {!! $meta['tracking_marketing_body'] !!} @endif
@endif
