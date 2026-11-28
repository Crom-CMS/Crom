<?php

declare(strict_types=1);

namespace Crom\View;

use Crom\Templates\Context;
use Crom\Templates\Runtime;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;

/**
 * Renders page_builder blocks through `partials/blocks/{type}` (theme) or
 * `crom::blocks.{type}` (package fallbacks).
 */
class PageBuilderRenderer
{
    /**
     * @param  iterable<int, array<string, mixed>>  $blocks
     */
    public function render(iterable $blocks, ?Runtime $runtime = null, ?Context $context = null): HtmlString
    {
        $html = '';

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            if ($type === '' || ! preg_match('/^[a-z][a-z0-9_]*$/', $type)) {
                continue;
            }

            $scope = $block;
            unset($scope['type']);

            if ($runtime instanceof Runtime) {
                $view = $this->resolveForRuntime($runtime, $type);
                if ($view === null) {
                    continue;
                }
                $html .= $runtime->renderView($view, $context ?? new Context([]), $scope);
            } else {
                $view = $this->resolveForBlade($type);
                if ($view === null) {
                    continue;
                }
                $html .= View::make($view, $scope)->render();
            }
        }

        return new HtmlString($html);
    }

    private function resolveForRuntime(Runtime $runtime, string $type): ?string
    {
        foreach (['partials.blocks.'.$type, 'blocks.'.$type] as $candidate) {
            if ($runtime->viewExists($candidate)) {
                return $candidate;
            }
        }

        return View::exists('crom::blocks.'.$type) ? 'crom::blocks.'.$type : null;
    }

    private function resolveForBlade(string $type): ?string
    {
        foreach (['partials.blocks.'.$type, 'blocks.'.$type, 'crom::blocks.'.$type] as $candidate) {
            if (View::exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
