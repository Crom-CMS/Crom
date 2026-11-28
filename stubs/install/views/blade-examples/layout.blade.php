<!doctype html>
<html lang="{{ $site->lang }}" dir="{{ $site->direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @cromSeo
    <link rel="alternate" type="application/xml" title="Sitemap" href="/sitemap.xml">
    {{-- Prebuilt starter CSS (no CDN). Replace with your own build if you prefer. --}}
    <link rel="stylesheet" href="/vendor/crom/starter.css">
    @yield('head')
</head>
<body class="bg-white text-zinc-800 antialiased">
    <div class="flex min-h-screen flex-col">
        @include('partials.header')

        <main class="flex-1">
            {{ $template_content }}
        </main>

        @include('partials.footer')
    </div>
    <x-crom::cookie-consent />
</body>
</html>
