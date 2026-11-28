<x-crom::layout :title="__('Permissions')">
    <x-crom::page-header :title="__('Permissions')" :subtitle="__('Reference of every ability you can assign to a group or user. Super admins skip these checks.')" />

    <div class="space-y-6">
        @foreach ($catalog as $section => $items)
            <section class="card overflow-hidden">
                <h2 class="border-b border-zinc-200 px-5 py-3 text-sm font-semibold">{{ $section }}</h2>
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Permission') }}</th>
                            <th scope="col">{{ __('Key') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td>{{ $item['label'] }}</td>
                                <td class="font-mono text-xs text-zinc-500">{{ $item['key'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>
</x-crom::layout>
