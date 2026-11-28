<section class="mx-auto max-w-2xl px-6 py-24 text-center">
    <p class="text-sm font-semibold uppercase tracking-wide text-zinc-500">404</p>
    <h1 class="mt-2 text-3xl font-bold tracking-tight text-zinc-900">{{ __('Page not found') }}</h1>
    <p class="mt-4 text-zinc-600">{{ __('Sorry, we couldn’t find the page you were looking for. It may have moved or never existed.') }}</p>
    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
        <a href="/" class="inline-flex rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-800">{{ __('Back to the home page') }}</a>
        <a href="/blog" class="inline-flex rounded-md px-4 py-2 text-sm font-medium text-zinc-700 ring-1 ring-zinc-200 hover:bg-zinc-50">{{ __('Browse the blog') }}</a>
    </div>
    <p class="mt-10 text-sm text-zinc-400">{{ __('Looking for something specific? Try the navigation or go back to the homepage.') }}</p>
</section>
