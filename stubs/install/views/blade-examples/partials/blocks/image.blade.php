<figure class="mx-auto max-w-5xl px-6 py-12">
    @if (!empty($image))
        <img src="{{ is_object($image) ? $image->url() : $image }}" alt="{{ $caption ?? '' }}" class="w-full rounded-lg object-cover">
    @endif
    @if (!empty($caption))
        <figcaption class="mt-3 text-center text-sm text-zinc-500">{{ $caption }}</figcaption>
    @endif
</figure>
