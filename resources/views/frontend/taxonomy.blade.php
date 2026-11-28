<section class="mx-auto max-w-5xl px-6 py-16">
    <h1 class="text-4xl font-bold tracking-tight text-zinc-900">#{{ $term->title() }}</h1>
    @if (filled($content ?? null))
        <div class="prose prose-zinc mt-6 max-w-2xl">{{ $content }}</div>
    @endif

    @if (count($entries))
        <ul class="mt-12 space-y-6">
            @foreach ($entries as $entry)
                <li>
                    <a href="{{ $entry->url() }}" class="text-xl font-semibold text-zinc-900 hover:text-indigo-600">{{ $entry->title() }}</a>
                    @if ($entry->date())
                        <p class="mt-1 text-sm text-zinc-500">{{ $entry->date()->format('F j, Y') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-12 text-zinc-500">Nothing tagged {{ $term->title() }} yet.</p>
    @endif
</section>
