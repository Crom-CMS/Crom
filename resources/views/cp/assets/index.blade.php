<x-crom::layout :title="__('Assets')">
    <x-crom::page-header :title="__('Assets')" :subtitle="__('Images and files used on your site.')" />
    <div class="card p-5">
        @include('crom::cp.partials.asset-browser', ['mode' => 'manage'])
    </div>
</x-crom::layout>
