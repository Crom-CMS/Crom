<x-crom::layout :title="__('Health')">
    <x-crom::page-header :title="__('Health')" :subtitle="__('Same checks as php artisan crom:doctor.')" />

    <div class="mb-4 flex gap-4 text-sm">
        <span class="rounded bg-zinc-900 px-2 py-1 text-white">{{ __('Failed') }}: {{ $report['failed'] }}</span>
        <span class="rounded bg-amber-100 px-2 py-1 text-amber-900">{{ __('Warned') }}: {{ $report['warned'] }}</span>
        <span class="text-zinc-500">Crom {{ $report['crom'] }}</span>
    </div>

    <div class="card overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left"><tr>
                <th class="px-4 py-2">{{ __('Status') }}</th>
                <th class="px-4 py-2">{{ __('Check') }}</th>
                <th class="px-4 py-2">{{ __('Detail') }}</th>
                <th class="px-4 py-2">{{ __('Fix') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($report['checks'] as $check)
                <tr class="border-t border-zinc-100 align-top">
                    <td class="px-4 py-2">
                        @if ($check['status'] === 'pass')
                            <span class="text-emerald-700 font-medium">PASS</span>
                        @elseif ($check['status'] === 'warn')
                            <span class="text-amber-700 font-medium">WARN</span>
                        @else
                            <span class="text-red-700 font-medium">FAIL</span>
                        @endif
                    </td>
                    <td class="px-4 py-2 font-medium">{{ $check['label'] }}</td>
                    <td class="px-4 py-2 text-zinc-600">{{ $check['message'] }}</td>
                    <td class="px-4 py-2 text-zinc-500">{{ $check['fix'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-crom::layout>
