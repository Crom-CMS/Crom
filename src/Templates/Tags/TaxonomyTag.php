<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\Term;
use Crom\Contracts\TaxonomyRepository;
use Crom\Templates\TagCall;

/**
 * `{{ taxonomy:tags sort="count:desc" limit="10" }} {{ title }} ({{ entries_count }}) {{ /taxonomy:tags }}`
 *
 * Params: from (instead of the method), collection (count only entries of these
 * collections, `blog|news`), sort (title, slug or count, with `:desc`), limit,
 * show_empty (terms without published entries are hidden by default), as.
 * Body variables: term fields, slug, title, url, entries_count, index, count,
 * first, last, total_results, no_results.
 */
class TaxonomyTag
{
    public function __construct(private readonly TaxonomyRepository $taxonomies) {}

    public function __invoke(TagCall $tag): mixed
    {
        $handle = $tag->method() ?? $tag->string('from');

        if ($handle === '') {
            $tag->fail('{{ taxonomy }} needs a taxonomy, e.g. {{ taxonomy:tags }}');
        }

        $previous = null;

        if ($site = $tag->string('site')) {
            $sites = app(\Crom\Sites\Sites::class);
            $previous = $sites->current();

            if ($site !== '*') {
                $sites->setCurrentHandle($site);
            }
        }

        try {
            return $this->render($tag, $handle);
        } finally {
            if ($previous) {
                app(\Crom\Sites\Sites::class)->setCurrent($previous);
            }
        }
    }

    private function render(TagCall $tag, string $handle): mixed
    {
        $taxonomy = $this->taxonomies->find($handle) ?? $tag->fail("Taxonomy [{$handle}] not found.");
        $collections = array_values(array_filter(explode('|', $tag->string('collection'))));
        $counts = $taxonomy->termCounts($collections === [] ? null : $collections);
        $showEmpty = in_array(strtolower($tag->string('show_empty', 'false')), ['true', '1', 'yes'], true);

        $count = fn (Term $term) => $counts[$term->slug()] ?? 0;

        [$field, $direction] = array_pad(explode(':', $tag->string('sort', 'title'), 2), 2, 'asc');
        $terms = $taxonomy->terms()
            ->filter(fn (Term $term) => $showEmpty || $count($term) > 0)
            ->sortBy(fn (Term $term) => match ($field) {
                'count' => $count($term),
                'slug' => $term->slug(),
                default => mb_strtolower($term->title()),
            }, SORT_REGULAR, strtolower($direction) === 'desc')
            ->map(function (Term $term) use ($count) {
                $values = $term->augmented();
                $values['entries_count'] = $count($term);

                return $values;
            })
            ->values();

        if ($limit = $tag->int('limit')) {
            $terms = $terms->take($limit);
        }

        $extra = ['no_results' => $terms->isEmpty(), 'total_results' => $terms->count()];

        if (! $tag->isPair()) {
            return null;
        }

        if ($as = $tag->string('as')) {
            return $tag->parse([$as => $terms] + $extra);
        }

        return $terms->isEmpty() ? $tag->parse($extra) : $tag->loop($terms, $extra);
    }
}
