<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Content\Term;
use Crom\Content\User;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Scheduling\PublishScheduled;
use Crom\Seo\Health\ScanContext;
use Crom\Seo\NotFoundLog;
use Crom\Sites\Sites;
use Crom\View\PageRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Serves entries at their URIs (registered as the application's fallback route).
 */
class FrontendController
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly PageRenderer $renderer,
        private readonly NotFoundLog $notFoundLog,
        private readonly Sites $sites,
        private readonly ResourceRouter $resources,
        private readonly ResourceController $resourcePages,
    ) {}

    public function __invoke(Request $request): Response
    {
        // Without cron, process due schedules at most once a minute.
        app(PublishScheduled::class)->runLazy();

        $site = $this->sites->current();
        $path = '/'.trim($request->path(), '/');
        $path = $path === '' ? '/' : $path;
        $uri = $this->sites->stripPrefix($path, $site);
        $entry = $this->entries->findByUri($uri, $site->handle());

        if (! $entry || $entry->url() === null) {
            $term = $this->findTerm($uri);

            if ($term) {
                return response($this->renderer->renderTerm($term, $request));
            }

            if ($match = $this->resources->match($request)) {
                return $this->resourcePages->show($request, $match[0], $match[1]);
            }

            return $this->notFound($request, $path);
        }

        if ($entry->published()) {
            return response($this->renderer->renderEntry($entry, $request));
        }

        if (! $this->canPreview($request)) {
            return $this->notFound($request, $path);
        }

        return response($this->renderer->renderEntry($entry, $request))->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function findTerm(string $uri): ?Term
    {
        foreach ($this->taxonomies->all() as $taxonomy) {
            if (($slug = $taxonomy->matchUri($uri)) !== null && ($term = $this->terms->find($taxonomy->handle(), $slug))) {
                return $term;
            }
        }

        return null;
    }

    private function canPreview(Request $request): bool
    {
        $user = Auth::guard('crom')->user();

        return $request->boolean('preview') && $user instanceof User && $user->can('cp');
    }

    private function notFound(Request $request, string $path): Response
    {
        // SEO health probes must never pollute the 404 log.
        if (! app(ScanContext::class)->active() && ! $request->attributes->get('crom.seo_health_scan')) {
            $this->notFoundLog->record($path === '' ? '/' : $path, $request->headers->get('referer'));
        }

        $template = $this->renderer->exists('errors/404') ? 'errors/404' : 'crom::frontend/404';

        return response($this->renderer->render($template, 'layout', null, $request), 404);
    }
}
