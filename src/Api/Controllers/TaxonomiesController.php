<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Api\Serializer;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Term;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TaxonomiesController
{
    use RespondsWithApi;

    public function __construct(
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly BlueprintRepository $blueprints,
    ) {}

    public function terms(Request $request, string $taxonomy): JsonResponse
    {
        return $this->cached($request, 'taxonomies', function () use ($request, $taxonomy) {
            $this->taxonomies->find($taxonomy) ?? abort(404);
            $opts = Serializer::queryOptions($request);

            $all = $this->terms->all($taxonomy)
                ->map(fn (Term $term) => $this->serializer()->term($term, $opts['fields'], $opts['includes']))
                ->values();

            $page = $opts['page'];
            $limit = $opts['limit'];
            $slice = $all->forPage($page, $limit)->values();
            $paginator = new \Illuminate\Pagination\LengthAwarePaginator($slice, $all->count(), $limit, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);

            return $this->json($this->serializer()->wrap(null, $paginator));
        });
    }

    public function showTerm(Request $request, string $taxonomy, string $slug): JsonResponse
    {
        return $this->cached($request, 'taxonomies', function () use ($request, $taxonomy, $slug) {
            $this->taxonomies->find($taxonomy) ?? abort(404);
            $opts = Serializer::queryOptions($request);
            $term = $this->terms->find($taxonomy, $slug) ?? abort(404);

            return $this->json($this->serializer()->wrap(
                $this->serializer()->term($term, $opts['fields'], $opts['includes'])
            ));
        });
    }

    public function storeTerm(Request $request, string $taxonomy): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'taxonomies')) {
            return $denied;
        }

        $this->applySite($request);
        $model = $this->taxonomies->find($taxonomy) ?? abort(404);
        $payload = $this->validatedTerm($request, $model->handle());
        $term = Term::make($model->handle(), $payload['slug'], $payload['data'])->setSite($payload['site']);
        $this->terms->save($term);
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap($this->serializer()->term($term)), 201);
    }

    public function updateTerm(Request $request, string $taxonomy, string $slug): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'taxonomies')) {
            return $denied;
        }

        $this->applySite($request);
        $term = $this->terms->find($taxonomy, $slug) ?? abort(404);
        $payload = $this->validatedTerm($request, $taxonomy, $term);

        $term->setData(array_replace($term->data(), $payload['data']));
        if ($request->has('slug') || isset($payload['slug'])) {
            $term->setSlug($payload['slug']);
        }
        $this->terms->save($term);
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap($this->serializer()->term($term)));
    }

    public function destroyTerm(Request $request, string $taxonomy, string $slug): JsonResponse
    {
        if ($denied = $this->gate()->authorizeWrite($request, 'taxonomies')) {
            return $denied;
        }

        $this->applySite($request);
        $term = $this->terms->find($taxonomy, $slug) ?? abort(404);
        $this->terms->delete($term);
        $this->cache()->bump();

        return $this->json(['data' => null, 'meta' => (object) [], 'links' => (object) []]);
    }

    /**
     * @return array{data: array, slug: string, site: string}
     */
    private function validatedTerm(Request $request, string $taxonomy, ?Term $existing = null): array
    {
        $model = $this->taxonomies->find($taxonomy) ?? abort(404);
        $blueprint = $this->blueprints->forTaxonomy($model);
        $flat = $request->has('data')
            ? (array) $request->input('data', [])
            : collect($request->all())->except(['slug', 'site', 'taxonomy'])->all();

        $validator = Validator::make($flat, $blueprint->rules($flat, ''));
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $blueprint->process($flat);
        $slug = (string) ($request->input('slug') ?? $data['slug'] ?? $existing?->slug() ?? '');
        unset($data['slug']);

        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'The slug field is required.']);
        }

        return [
            'data' => $data,
            'slug' => $slug,
            'site' => (string) ($request->input('site') ?? $existing?->site() ?? app(\Crom\Sites\Sites::class)->current()->handle()),
        ];
    }
}
