<section class="mx-auto max-w-3xl px-6 py-12">
    @if (!empty($video['embed_url'] ?? null) || !empty($video['url'] ?? null) || (is_string($video ?? null) && $video !== ''))
        @php
            $embed = is_array($video ?? null) ? ($video['embed_url'] ?? $video['url'] ?? '') : (string) $video;
        @endphp
        <div class="aspect-video overflow-hidden rounded-lg bg-zinc-900 ring-1 ring-zinc-200">
            <iframe src="{{ $embed }}" title="{{ $caption ?? 'Video' }}" class="h-full w-full" allowfullscreen loading="lazy"></iframe>
        </div>
    @endif
    @if (!empty($caption))
        <p class="mt-3 text-center text-sm text-zinc-500">{{ $caption }}</p>
    @endif
</section>
