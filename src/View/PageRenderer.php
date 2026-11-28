<?php

declare(strict_types=1);

namespace Crom\View;

use Crom\Content\Entry;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

/**
 * Renders a front-end page: the template first, then the layout around it.
 *
 * Both are rendered inside one view "render cycle", so sections defined by the
 * template (@section / {{ section:name }}) are available to the layout.
 */
class PageRenderer
{
    public function __construct(
        private readonly Factory $views,
        private readonly Cascade $cascade,
        private readonly CurrentPage $page,
    ) {}

    public function renderEntry(Entry $entry, Request $request): string
    {
        $collection = $entry->collection();

        $template = $entry->template() ?: $collection?->template() ?: 'default';

        if (! self::validName($template)) {
            throw new \InvalidArgumentException("Invalid template name [{$template}]: use letters, numbers, dashes, underscores and slashes.");
        }

        return $this->render(
            $template,
            $collection ? $collection->layout() : 'layout',
            $entry,
            $request,
        );
    }

    /**
     * A term page: the term's values, plus "term", "taxonomy" and its published "entries".
     */
    public function renderTerm(Term $term, Request $request): string
    {
        $taxonomy = $term->taxonomy() ?? Taxonomy::make($term->taxonomyHandle());
        $template = $taxonomy->template();

        if (! self::validName($template)) {
            throw new \InvalidArgumentException("Invalid template name [{$template}]: use letters, numbers, dashes, underscores and slashes.");
        }

        $entries = $term->entries();
        $collections = $taxonomy->collections();

        if (count($collections) !== 1) {
            $entries->orderBy('date', 'desc')->orderBy('title');
        }

        if ($template === Taxonomy::DEFAULT_TEMPLATE && ! $this->exists($template)) {
            $template = 'crom::frontend/taxonomy';
        }

        return $this->render($template, $taxonomy->layout(), null, $request, array_merge($term->augmented()->all(), [
            'term' => $term,
            'taxonomy' => $taxonomy,
            'entries' => $entries->get(),
        ]), $term);
    }

    public function render(string $template, string|false $layout, ?Entry $entry, Request $request, array $extra = [], ?Term $term = null): string
    {
        $data = array_merge($this->cascade->make($entry, $request), $extra);
        $this->page->set($entry, $data, $term);

        $this->views->incrementRender();

        try {
            $content = $this->views->make($this->viewName($template), $data)->render();

            if ($layout !== false && $this->views->exists($this->viewName($layout))) {
                $content = $this->views->make($this->viewName($layout), array_merge($data, [
                    'template_content' => new HtmlString($content),
                ]))->render();
            }
        } finally {
            $this->views->decrementRender();
            $this->views->flushStateIfDoneRendering();
        }

        return $content;
    }

    public function exists(string $template): bool
    {
        return $this->views->exists($this->viewName($template));
    }

    /**
     * Template and layout names are plain view paths ("blog/show"): no "..", no "namespace::" views.
     */
    public static function validName(string $name): bool
    {
        return (bool) preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', trim($name, '/'));
    }

    private function viewName(string $template): string
    {
        return str_replace('/', '.', trim($template, '/'));
    }
}
