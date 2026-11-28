<section class="relative overflow-hidden bg-zinc-900 text-white">
    @if (!empty($image))
        <img src="{{ is_object($image) ? $image->url() : $image }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-40">
    @endif
    <div class="relative mx-auto max-w-5xl px-6 py-24 sm:py-32">
        @if (!empty($heading))
            <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">{{ $heading }}</h1>
        @endif
        @if (!empty($text))
            <p class="mt-4 max-w-2xl text-lg text-zinc-200">{{ $text }}</p>
        @endif
        @if (!empty($button_label) && !empty($button_url))
            <a href="{{ $button_url }}" class="mt-8 inline-flex rounded-md bg-white px-5 py-2.5 text-sm font-semibold text-zinc-900 hover:bg-zinc-100">{{ $button_label }}</a>
        @endif
    </div>
</section>
