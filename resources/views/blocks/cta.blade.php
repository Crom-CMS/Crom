<section class="bg-indigo-600 py-16 text-white">
    <div class="mx-auto max-w-3xl px-6 text-center">
        @if (!empty($heading))
            <h2 class="text-3xl font-bold tracking-tight">{{ $heading }}</h2>
        @endif
        @if (!empty($text))
            <p class="mt-3 text-indigo-100">{{ $text }}</p>
        @endif
        @if (!empty($button_label) && !empty($button_url))
            <a href="{{ $button_url }}" class="mt-8 inline-flex rounded-md bg-white px-5 py-2.5 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">{{ $button_label }}</a>
        @endif
    </div>
</section>
