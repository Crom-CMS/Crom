@if (! empty($blocks))
    <x-crom::page-builder :blocks="$blocks" />
@else
    <article class="mx-auto max-w-3xl px-6 py-16">
        <h1 class="text-4xl font-bold tracking-tight text-zinc-900">{{ $title }}</h1>
        @if ($content)
            <div class="prose prose-zinc mt-8 max-w-none">{{ $content }}</div>
        @endif
    </article>
@endif
