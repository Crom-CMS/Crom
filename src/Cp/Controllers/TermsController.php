<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Taxonomy;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Pages hosting the term editor, and term deletion.
 */
class TermsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
    ) {}

    public function create(string $taxonomy): View
    {
        $this->authorize('taxonomies');

        return view('crom::cp.terms.edit', ['taxonomy' => $this->taxonomy($taxonomy), 'slug' => null]);
    }

    public function edit(string $taxonomy, string $term): View
    {
        $this->authorize('taxonomies');
        $model = $this->taxonomy($taxonomy);
        abort_unless($this->terms->find($model->handle(), $term), 404);

        return view('crom::cp.terms.edit', ['taxonomy' => $model, 'slug' => $term]);
    }

    public function destroy(string $taxonomy, string $term): RedirectResponse
    {
        $this->authorize('taxonomies');
        $model = $this->taxonomy($taxonomy);
        $found = $this->terms->find($model->handle(), $term) ?? abort(404);

        $found->delete();

        return redirect()->route('crom.taxonomies.show', $model->handle())->with('crom.status', __('Term deleted.'));
    }

    private function taxonomy(string $handle): Taxonomy
    {
        return $this->taxonomies->find($handle) ?? abort(404);
    }
}
