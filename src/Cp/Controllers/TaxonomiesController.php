<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Lists, creates and configures taxonomies; shows a taxonomy's terms.
 */
class TaxonomiesController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly CollectionRepository $collections,
    ) {}

    public function index(): View
    {
        $this->authorize('taxonomies');

        return view('crom::cp.taxonomies.index', [
            'taxonomies' => $this->taxonomies->all(),
            'collections' => $this->collectionChoices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('taxonomies');
        $data = $this->validated($request, true);
        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->taxonomies->find($handle)) {
            return back()->withErrors(['handle' => __('A taxonomy with this handle already exists, or the handle is invalid.')])->withInput();
        }

        $taxonomy = Taxonomy::make($handle, $this->config([], $data));
        $this->taxonomies->save($taxonomy);

        return redirect()->route('crom.taxonomies.show', $handle)->with('crom.status', __('Taxonomy created.'));
    }

    public function show(Request $request, string $taxonomy): View
    {
        $this->authorize('taxonomies');
        $model = $this->find($taxonomy);
        $counts = $model->termCounts();
        $search = trim((string) $request->query('q', ''));

        $terms = $model->terms()
            ->filter(fn (Term $term) => $search === '' || Str::contains(Str::lower($term->title().' '.$term->slug()), Str::lower($search)))
            ->values();

        return view('crom::cp.taxonomies.show', [
            'taxonomy' => $model,
            'terms' => $terms,
            'counts' => $counts,
            'search' => $search,
            'collections' => $this->collectionChoices(),
        ]);
    }

    public function update(Request $request, string $taxonomy): RedirectResponse
    {
        $this->authorize('taxonomies');
        $model = $this->find($taxonomy);
        $data = $this->validated($request, false);

        $this->taxonomies->save(Taxonomy::make($model->handle(), $this->config($model->config(), $data)));

        return redirect()->route('crom.taxonomies.show', $model->handle())->with('crom.status', __('Taxonomy saved.'));
    }

    public function destroy(string $taxonomy): RedirectResponse
    {
        $this->authorize('taxonomies');
        $model = $this->find($taxonomy);

        $this->terms->deleteTaxonomy($model->handle());
        $this->taxonomies->delete($model);

        return redirect()->route('crom.taxonomies.index')->with('crom.status', __('Taxonomy deleted.'));
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => $creating ? ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'] : ['prohibited'],
            'route' => ['nullable', 'string', 'max:200', 'regex:#^/?[A-Za-z0-9_\-/]*\{slug\}[A-Za-z0-9_\-/]*$#'],
            'collections' => ['array'],
            'collections.*' => ['string', Rule::in($this->collections->all()->keys()->all())],
        ], [
            'route.regex' => __('The route must contain {slug}, for example /blog/tags/{slug}.'),
        ]);
    }

    private function config(array $config, array $data): array
    {
        $config['title'] = $data['title'];
        $route = trim((string) ($data['route'] ?? ''));
        $collections = array_values($data['collections'] ?? []);

        if ($route === '') {
            unset($config['route']);
        } else {
            $config['route'] = '/'.trim($route, '/');
        }

        if ($collections === []) {
            unset($config['collections']);
        } else {
            $config['collections'] = $collections;
        }

        return $config;
    }

    /**
     * @return array<string, string>
     */
    private function collectionChoices(): array
    {
        return $this->collections->all()->mapWithKeys(fn ($collection) => [$collection->handle() => $collection->title()])->all();
    }

    private function find(string $handle): Taxonomy
    {
        return $this->taxonomies->find($handle) ?? abort(404);
    }
}
