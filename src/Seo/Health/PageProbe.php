<?php

declare(strict_types=1);

namespace Crom\Seo\Health;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Http\ResourceController;
use Crom\Resources\Resource;
use Crom\View\PageRenderer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Renders pages for SEO checks without going through HTTP middleware
 * (no static cache writes, no 404 log, no analytics/consent injection pollution).
 */
final class PageProbe
{
    public function __construct(
        private readonly PageRenderer $renderer,
        private readonly ScanContext $context,
        private readonly ResourceController $resourcePages,
    ) {}

    public function renderEntry(Entry $entry): string
    {
        return (string) $this->context->run(function () use ($entry) {
            $request = Request::create($entry->url() ?: '/', 'GET');
            $request->attributes->set('crom.seo_health_scan', true);

            return $this->renderer->renderEntry($entry, $request);
        });
    }

    public function renderTerm(Term $term): string
    {
        return (string) $this->context->run(function () use ($term) {
            $request = Request::create($term->url() ?: '/', 'GET');
            $request->attributes->set('crom.seo_health_scan', true);

            return $this->renderer->renderTerm($term, $request);
        });
    }

    public function renderResource(Resource $resource, Model $model): string
    {
        return (string) $this->context->run(function () use ($resource, $model) {
            $uri = $resource->uri($model) ?: '/';
            $request = Request::create($uri, 'GET');
            $request->attributes->set('crom.seo_health_scan', true);
            $bindings = $this->bindingsFromRoute($resource, $model);
            $response = $this->resourcePages->show($request, $resource, $bindings);

            return (string) $response->getContent();
        });
    }

    /**
     * @return array<string, string>
     */
    private function bindingsFromRoute(Resource $resource, Model $model): array
    {
        $pattern = $resource->route() ?? '';
        $bindings = [];
        if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $pattern, $m)) {
            foreach ($m[1] as $key) {
                $bindings[$key] = (string) data_get($model, $key);
            }
        }

        return $bindings;
    }
}
