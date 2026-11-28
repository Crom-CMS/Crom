<article class="mx-auto max-w-3xl px-6 py-16">
    <a href="/blog" class="text-sm text-indigo-600">&larr; All posts</a>

    <h1 class="mt-4 text-4xl font-bold tracking-tight text-zinc-900">{{ $title }}</h1>
    <p class="mt-3 text-sm text-zinc-500">
        <time datetime="{{ $date?->toIso8601String() }}">{{ $date?->format('j F Y') }}</time>
        &middot; {{ max(1, (int) ceil(str_word_count(strip_tags((string) $content)) / 200)) }} min read
    </p>

    @if ($image)
        <img src="{{ $image->url }}" alt="{{ $image->alt }}" width="{{ $image->width }}" height="{{ $image->height }}" class="mt-8 w-full rounded-xl">
    @endif

    <div class="prose prose-zinc mt-10 max-w-none">{{ $content }}</div>

    @if (! empty($tags))
        <ul class="mt-10 flex flex-wrap gap-2" aria-label="Tags">
            @foreach ($tags as $tag)
                <li><a href="{{ $tag->url }}" class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-700 hover:bg-indigo-50 hover:text-indigo-700">#{{ $tag->title }}</a></li>
            @endforeach
        </ul>
    @endif
</article>
