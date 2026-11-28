<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Contracts\EntryRepository;
use Crom\Contracts\TermRepository;
use Crom\Resources\ResourceManager;
use Crom\Seo\SocialImage\SocialImageService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves cached Open Graph PNGs at `/!/crom/og/...`.
 */
final class SocialImageController
{
    public function __construct(
        private readonly SocialImageService $images,
        private readonly EntryRepository $entries,
        private readonly TermRepository $terms,
        private readonly ResourceManager $resources,
    ) {}

    public function entry(string $site, string $entry): Response
    {
        if (! $this->images->enabled()) {
            abort(404);
        }

        $model = $this->entries->find($entry) ?? abort(404);
        if ($model->site() && $model->site() !== $site) {
            abort(404);
        }

        return $this->png($this->images->ensureEntry($model));
    }

    public function term(string $site, string $taxonomy, string $slug): Response
    {
        if (! $this->images->enabled()) {
            abort(404);
        }

        $term = $this->terms->find($taxonomy, $slug) ?? abort(404);
        if ($term->site() !== '' && $term->site() !== $site) {
            abort(404);
        }

        return $this->png($this->images->ensureTerm($term));
    }

    public function resource(string $site, string $resource, string $id): Response
    {
        if (! $this->images->enabled()) {
            abort(404);
        }

        $configured = $this->resources->find($resource) ?? abort(404);
        if ($configured->route() === null) {
            abort(404);
        }

        $model = $configured->find($id) ?? abort(404);

        return $this->png($this->images->ensureResource($configured, $model));
    }

    private function png(string $path): BinaryFileResponse
    {
        return response()->file($path, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
