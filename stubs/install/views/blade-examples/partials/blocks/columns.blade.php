<section class="mx-auto max-w-5xl px-6 py-12">
    <div class="grid gap-8 md:grid-cols-{{ max(1, min(3, count($columns ?? []))) }}">
        @foreach ($columns ?? [] as $column)
            <div class="prose prose-zinc max-w-none">{{ $column['content'] ?? '' }}</div>
        @endforeach
    </div>
</section>
