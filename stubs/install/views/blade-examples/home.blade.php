<section class="mx-auto max-w-5xl px-6 py-20">
    <h1 class="text-4xl font-bold tracking-tight text-zinc-900 sm:text-5xl">{{ $title }}</h1>
    @if ($tagline = crom_global('settings', 'tagline'))
        <p class="mt-4 max-w-2xl text-lg text-zinc-600">{{ $tagline }}</p>
    @endif
    @if ($content)
        <div class="prose prose-zinc mt-8 max-w-2xl">{{ $content }}</div>
    @endif
</section>

<section class="border-t border-zinc-100 bg-zinc-50">
    <div class="mx-auto max-w-5xl px-6 py-16">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-zinc-500">Latest posts</h2>

        <div class="mt-6 grid gap-10 sm:grid-cols-3">
            @forelse (Crom::entries('blog')->where('status', 'published')->limit(3)->get() as $post)
                @include('partials.post-card', ['post' => $post])
            @empty
                <p class="text-zinc-500">No posts yet.</p>
            @endforelse
        </div>
    </div>
</section>
