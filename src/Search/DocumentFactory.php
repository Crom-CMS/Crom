<?php

declare(strict_types=1);

namespace Crom\Search;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds SearchDocument instances from entries, terms and custom resources.
 */
final class DocumentFactory
{
    /**
     * @param  array<string, int>  $fields
     */
    public function fromEntry(Entry $entry, array $fields): ?SearchDocument
    {
        if (! $entry->published() || ! $entry->id()) {
            return null;
        }

        if ($entry->get('seo.noindex') || $entry->get('seo.sitemap_exclude')) {
            return null;
        }

        $values = [];

        foreach (array_keys($fields) as $handle) {
            $raw = $handle === 'title' ? $entry->title() : $entry->get($handle);
            $values[$handle] = $this->plain($raw);
        }

        if (($values['title'] ?? '') === '' && ($values['content'] ?? '') === '') {
            $values['title'] = $entry->title();
        }

        return new SearchDocument(
            'entry:'.$entry->id(),
            $entry->site(),
            'entry',
            $entry->title(),
            $entry->url(),
            $values,
            (string) $entry->id(),
        );
    }

    /**
     * @param  array<string, int>  $fields
     */
    public function fromTerm(Term $term, array $fields): ?SearchDocument
    {
        if (! $term->slug()) {
            return null;
        }

        $values = [];
        foreach (array_keys($fields) as $handle) {
            $raw = match ($handle) {
                'title' => $term->title(),
                'content' => $term->get('content') ?? $term->get('description'),
                default => $term->get($handle),
            };
            $values[$handle] = $this->plain($raw);
        }

        return new SearchDocument(
            'term:'.$term->taxonomyHandle().'::'.$term->slug(),
            $term->site(),
            'term',
            $term->title(),
            $term->url(),
            $values,
            $term->taxonomyHandle().'::'.$term->slug(),
        );
    }

    /**
     * @param  array<string, int>  $fields
     */
    public function fromResource(Resource $resource, Model $model, array $fields): ?SearchDocument
    {
        if (! $model->getKey()) {
            return null;
        }

        $values = [];
        foreach (array_keys($fields) as $handle) {
            if ($handle === 'title') {
                $values[$handle] = $this->plain($resource->titleOf($model));

                continue;
            }

            // Never index attributes outside the blueprint / title_field.
            if (! $resource->isExposable($handle)) {
                continue;
            }

            $values[$handle] = $this->plain(data_get($model, $handle));
        }

        if (($values['title'] ?? '') === '') {
            $values['title'] = $resource->titleOf($model);
        }

        // Site is index partitioning metadata only (not a searchable content field).
        $site = app(\Crom\Sites\Sites::class)->default()->handle();

        return new SearchDocument(
            'resource:'.$resource->handle().':'.$model->getKey(),
            $site,
            'resource',
            $resource->titleOf($model),
            $resource->url($model) ?? '',
            $values,
            $resource->handle().':'.$model->getKey(),
        );
    }

    private function plain(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_array($value)) {
            return $this->plain(implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)));
        }

        $text = strip_tags((string) $value);

        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
