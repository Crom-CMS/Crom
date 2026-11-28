<section class="mx-auto max-w-3xl px-6 py-12">
    <h1 class="text-3xl font-semibold tracking-tight">Search</h1>
    <form action="/search" method="get" role="search" class="mt-6 flex gap-2">
        <label for="q" class="sr-only">Query</label>
        <input id="q" type="search" name="q" value="{{ request('q') }}" class="flex-1 rounded-md border border-zinc-300 px-3 py-2" placeholder="Search the site…">
        <button type="submit" class="rounded-md bg-zinc-900 px-4 py-2 text-white">Search</button>
    </form>

    @php
        $q = trim((string) request('q', ''));
        $results = $q !== '' ? \Crom\Facades\Crom::search()->query($q)->paginate(10) : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
    @endphp

    @if ($q === '')
        <p class="mt-8 text-zinc-600">Type a query to search.</p>
    @elseif ($results->isEmpty())
        <p class="mt-8 text-zinc-600">No results for “{{ $q }}”.</p>
    @else
        <p class="mt-6 text-sm text-zinc-500">{{ $results->total() }} {{ Str::plural('result', $results->total()) }}</p>
        <ul class="mt-4 space-y-6">
            @foreach ($results as $hit)
                <li>
                    <a href="{{ $hit->url }}" class="text-lg font-medium text-indigo-700 hover:underline">{{ $hit->title }}</a>
                    <p class="mt-1 text-sm text-zinc-600">{!! $hit->snippet !!}</p>
                </li>
            @endforeach
        </ul>
        <div class="mt-8">{{ $results->withQueryString()->links() }}</div>
    @endif
</section>
