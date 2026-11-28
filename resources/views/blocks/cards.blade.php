<section class="mx-auto max-w-5xl px-6 py-12">
    @if (!empty($heading))
        <h2 class="mb-8 text-3xl font-bold tracking-tight text-zinc-900">{{ $heading }}</h2>
    @endif
    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($cards ?? [] as $card)
            <article class="rounded-lg bg-zinc-50 p-6 ring-1 ring-zinc-200">
                @if (!empty($card['image']))
                    @php $img = $card['image']; @endphp
                    <img src="{{ is_object($img) ? $img->url() : $img }}" alt="" class="mb-4 aspect-video w-full rounded-md object-cover">
                @endif
                @if (!empty($card['title']))
                    <h3 class="text-lg font-semibold text-zinc-900">{{ $card['title'] }}</h3>
                @endif
                @if (!empty($card['text']))
                    <p class="mt-2 text-sm text-zinc-600">{{ $card['text'] }}</p>
                @endif
            </article>
        @endforeach
    </div>
</section>
