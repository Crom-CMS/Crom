<x-crom::layout :title="__('GraphiQL')">
    <x-crom::page-header :title="__('GraphiQL')" :subtitle="__('Explore the GraphQL API. Use an API token in the Authorization header.')" />

    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800" style="height: min(70vh, 720px)">
        <div id="crom-graphiql" class="h-full w-full" data-endpoint="{{ $endpoint }}"></div>
    </div>

    @push('scripts')
        <link rel="stylesheet" href="{{ \Crom\Cp\CpAssets::url('graphiql.css') }}">
        <script src="{{ \Crom\Cp\CpAssets::url('graphiql.js') }}" defer></script>
    @endpush
</x-crom::layout>
