<article class="group">
    @if ($post->image)
        <a href="{{ $post->url }}" class="block overflow-hidden rounded-lg bg-zinc-100">
            <img src="{{ $post->image->url }}" alt="{{ $post->image->alt }}" class="aspect-[16/9] w-full object-cover transition group-hover:scale-105" loading="lazy">
        </a>
    @endif
    <p class="mt-3 text-xs text-zinc-500"><time datetime="{{ $post->date?->toIso8601String() }}">{{ $post->date?->format('j F Y') }}</time></p>
    <h3 class="mt-1 text-lg font-semibold text-zinc-900"><a href="{{ $post->url }}" class="hover:text-indigo-600">{{ $post->title }}</a></h3>
    @if ($post->excerpt)
        <p class="mt-2 text-sm text-zinc-600">{{ $post->excerpt }}</p>
    @endif
</article>
