@props(['blocks' => []])
{!! app(\Crom\View\PageBuilderRenderer::class)->render($blocks ?? []) !!}
