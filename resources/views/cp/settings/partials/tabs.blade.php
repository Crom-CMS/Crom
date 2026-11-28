@php
    /** @var array<string, string> $tabs */
    /** @var string $tab */
@endphp
<nav class="mb-6 flex flex-wrap gap-1 border-b border-zinc-200 dark:border-zinc-800" aria-label="{{ __('Settings') }}">
    @foreach ($tabs as $key => $label)
        <a href="{{ route('crom.settings.show', $key) }}"
           @class([
               'border-b-2 px-3 py-2 text-sm font-medium',
               'border-accent-600 text-accent-700 dark:text-accent-300' => $tab === $key,
               'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key,
           ])
           @if($tab === $key) aria-current="page" @endif>
            {{ $label }}
        </a>
    @endforeach
</nav>

@if (session('crom.status'))
    <div class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-200 dark:ring-emerald-900" role="status">
        {!! nl2br(e(session('crom.status'))) !!}
    </div>
@endif
