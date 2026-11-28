@php $size = ($size ?? null)?->value ?? ($size ?? 'md'); @endphp
<div aria-hidden="true" @class([
    'h-8' => $size === 'sm',
    'h-16' => $size === 'md' || ! in_array($size, ['sm', 'lg'], true),
    'h-28' => $size === 'lg',
])></div>
