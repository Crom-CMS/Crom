@props(['title', 'back' => null, 'subtitle' => null])
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back['url'] }}" class="mb-1 inline-flex items-center gap-1 text-sm text-zinc-500 hover:text-zinc-900">
                <x-crom::icon name="arrow-left" class="h-4 w-4" /> {{ $back['label'] }}
            </a>
        @endif
        <h1 class="page-title truncate">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-sm text-zinc-500">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
