@props(['handle'])
@php
    $cromForm = crom_form($handle);
@endphp
@if ($cromForm)
    @if ($slot->isEmpty())
        {{ $cromForm->render($attributes->getAttributes()) }}
    @else
        {{ $cromForm->open($attributes->getAttributes()) }}
            {{ $slot }}
        {{ $cromForm->close() }}
    @endif
@endif
