@props(['title'])
@php
    $cp = app(\Crom\Settings\Settings::class)->bag('cp');
    $siteName = app(\Crom\Settings\Settings::class)->siteName();
    $cpName = (string) ($cp['name'] ?? 'Crom');
    $hideBranding = (bool) ($cp['hide_branding'] ?? false);
    $accent = (string) ($cp['accent'] ?? '');
    $logo = $cp['logo'] ?? null;
    $logoUrl = is_string($logo) && $logo !== '' ? app(\Crom\Contracts\AssetRepository::class)->find($logo)?->url() : null;
    $bg = $cp['login_background'] ?? null;
    $bgUrl = is_string($bg) && $bg !== '' ? app(\Crom\Contracts\AssetRepository::class)->find($bg)?->url() : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · {{ $siteName }}</title>
    <link rel="stylesheet" href="{{ \Crom\Cp\CpAssets::url('crom.css') }}">
    @if ($accent !== '')
        <style>:root { --color-accent-600: {{ $accent }}; --color-accent-700: {{ $accent }}; }</style>
    @endif
</head>
<body class="flex min-h-full items-center justify-center bg-zinc-50 px-4 py-12 text-zinc-900 antialiased"
      @if ($bgUrl) style="background-image: url('{{ $bgUrl }}'); background-size: cover; background-position: center;" @endif>
<main class="w-full max-w-sm">
    <div class="mb-8 flex flex-col items-center gap-3 text-center">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" alt="" class="h-10 w-auto max-w-[10rem] object-contain">
        @else
            <span class="grid h-10 w-10 place-items-center rounded-lg bg-accent-600 text-lg font-bold text-white">{{ mb_substr($cpName, 0, 1) }}</span>
        @endif
        <h1 class="text-xl font-semibold tracking-tight">{{ $title }}</h1>
        <p class="text-sm text-zinc-500">{{ $cpName }} · {{ $siteName }}</p>
    </div>

    @if (session('crom.status'))
        <div class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">{{ session('crom.status') }}</div>
    @endif

    <div class="card p-6">
        {{ $slot }}
    </div>

    @unless ($hideBranding)
        <p class="mt-6 text-center text-xs text-zinc-400">Crom</p>
    @endunless
</main>
</body>
</html>
