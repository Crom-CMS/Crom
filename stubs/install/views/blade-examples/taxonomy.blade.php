<section class="mx-auto max-w-5xl px-6 py-16">
    <a href="/blog" class="text-sm text-indigo-600">&larr; All posts</a>
    <h1 class="mt-4 text-4xl font-bold tracking-tight text-zinc-900">#{{ $title }}</h1>
    @if ($content)
        <div class="prose prose-zinc mt-6 max-w-2xl">{{ $content }}</div>
    @endif

    @if ($entries->isNotEmpty())
        <div class="mt-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($entries as $post)
                @include('partials.post-card', ['post' => $post])
            @endforeach
        </div>
    @else
        <p class="mt-12 text-zinc-500">Nothing tagged {{ $title }} yet.</p>
    @endif
</section>
