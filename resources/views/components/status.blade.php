@props(['status'])
@if ($status === 'published')
    <span {{ $attributes->merge(['class' => 'badge badge-published']) }}><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>{{ __('Published') }}</span>
@elseif ($status === 'scheduled')
    <span {{ $attributes->merge(['class' => 'badge badge-draft']) }}><span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>{{ __('Scheduled') }}</span>
@elseif ($status === 'in_review')
    <span {{ $attributes->merge(['class' => 'badge badge-draft']) }}><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>{{ __('In review') }}</span>
@else
    <span {{ $attributes->merge(['class' => 'badge badge-draft']) }}><span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>{{ __('Draft') }}</span>
@endif
