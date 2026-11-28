@props(['entry' => null])
{{ app(\Crom\Seo\SeoTags::class)->render($entry) }}
