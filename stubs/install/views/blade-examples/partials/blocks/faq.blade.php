<section class="mx-auto max-w-3xl px-6 py-12">
    @if (!empty($heading))
        <h2 class="mb-8 text-3xl font-bold tracking-tight text-zinc-900">{{ $heading }}</h2>
    @endif
    <div class="divide-y divide-zinc-200 border-y border-zinc-200">
        @foreach ($items ?? [] as $item)
            <details class="group py-4">
                <summary class="cursor-pointer list-none font-medium text-zinc-900">{{ $item['question'] ?? '' }}</summary>
                <p class="mt-2 text-sm text-zinc-600">{{ $item['answer'] ?? '' }}</p>
            </details>
        @endforeach
    </div>
</section>
