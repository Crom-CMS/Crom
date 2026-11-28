@php($posts = Crom::entries('blog')->where('status', 'published')->paginate(9))

<section class="mx-auto max-w-5xl px-6 py-16">
    <h1 class="text-4xl font-bold tracking-tight text-zinc-900">{{ $title }}</h1>
    @if ($content)
        <div class="prose prose-zinc mt-6 max-w-2xl">{{ $content }}</div>
    @endif

    <div class="mt-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($posts as $post)
            @include('partials.post-card', ['post' => $post])
        @endforeach
    </div>

    @if ($posts->isEmpty())
        <p class="mt-12 text-zinc-500">No posts yet.</p>
    @endif

    @if ($posts->hasPages())
        <nav class="mt-12 flex items-center justify-between text-sm" aria-label="Pagination">
            @if ($posts->previousPageUrl())<a href="{{ $posts->previousPageUrl() }}" class="text-indigo-600">&larr; Newer posts</a>@else<span></span>@endif
            <span class="text-zinc-500">Page {{ $posts->currentPage() }} of {{ $posts->lastPage() }}</span>
            @if ($posts->nextPageUrl())<a href="{{ $posts->nextPageUrl() }}" class="text-indigo-600">Older posts &rarr;</a>@else<span></span>@endif
        </nav>
    @endif
</section>
