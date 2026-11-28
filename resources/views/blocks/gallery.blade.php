<section class="mx-auto max-w-5xl px-6 py-12">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
        @foreach ((is_array($images ?? null) ? $images : array_filter([$images ?? null])) as $image)
            @if ($image)
                <img src="{{ is_object($image) ? $image->url() : $image }}" alt="" class="aspect-square w-full rounded-md object-cover">
            @endif
        @endforeach
    </div>
</section>
