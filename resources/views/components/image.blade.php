@props([
    'src' => null,
    'width' => null,
    'height' => null,
    'fit' => 'contain',
    'format' => null,
    'quality' => null,
    'srcset' => null,
    'sizes' => null,
    'alt' => null,
    'loading' => 'lazy',
])

@php
    use Crom\Content\Asset;
    use Crom\Imaging\ImageGenerator;

    $asset = $src instanceof Asset ? $src : (is_string($src) && $src !== '' ? \Crom\Facades\Crom::asset($src) : null);
    $images = app(ImageGenerator::class);
    $params = array_filter([
        'w' => $width,
        'h' => $height,
        'fit' => $fit,
        'fm' => $format,
        'q' => $quality,
    ], fn ($v) => $v !== null && $v !== '');
    $url = $asset ? $images->url($asset, $params) : '';
    $srcsetValue = '';
    if ($asset && $srcset) {
        $widths = is_array($srcset) ? $srcset : array_map('intval', preg_split('/[,\s]+/', (string) $srcset) ?: []);
        $srcsetValue = $images->srcset($asset, $widths, $params);
    }
    $altText = $alt ?? $asset?->alt() ?? '';
@endphp

@if ($url !== '')
    <img src="{{ $url }}" alt="{{ $altText }}"
         @if ($srcsetValue !== '') srcset="{{ $srcsetValue }}" @endif
         @if ($sizes) sizes="{{ $sizes }}" @endif
         @if ($width) width="{{ (int) $width }}" @endif
         @if ($height) height="{{ (int) $height }}" @endif
         loading="{{ $loading }}"
         {{ $attributes }}>
@endif
