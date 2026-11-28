<x-crom::layout :title="$title">
    <x-crom::page-header :title="$title" />
    <p class="mb-4 text-sm text-zinc-500">{{ __('Scan published, indexable content for SEO problems. Scans are chunked so they work on shared hosting.') }}</p>

    @livewire('crom-seo-health')
</x-crom::layout>
