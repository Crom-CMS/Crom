<section class="bg-zinc-50 py-12">
    <div class="mx-auto grid max-w-5xl gap-6 px-6 md:grid-cols-2">
        @foreach ($items ?? [] as $item)
            <blockquote class="rounded-lg bg-white p-6 shadow-sm ring-1 ring-zinc-200">
                <p class="text-zinc-700">“{{ $item['quote'] ?? '' }}”</p>
                <footer class="mt-4 text-sm font-medium text-zinc-900">
                    {{ $item['name'] ?? '' }}
                    @if (!empty($item['role']))
                        <span class="font-normal text-zinc-500"> — {{ $item['role'] }}</span>
                    @endif
                </footer>
            </blockquote>
        @endforeach
    </div>
</section>
