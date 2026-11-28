@php $right = ($image_position ?? null)?->value ?? ($image_position ?? 'left'); $right = $right === 'right'; @endphp
<section class="mx-auto max-w-5xl px-6 py-12">
    <div class="grid items-center gap-10 md:grid-cols-2">
        <div @class(['md:order-2' => $right])>
            @if (!empty($image))
                <img src="{{ is_object($image) ? $image->url() : $image }}" alt="" class="w-full rounded-lg object-cover">
            @endif
        </div>
        <div @class(['md:order-1' => $right])>
            @if (!empty($content))
                <div class="prose prose-zinc max-w-none">{{ $content }}</div>
            @endif
        </div>
    </div>
</section>
