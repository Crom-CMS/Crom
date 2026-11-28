<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Search\SearchDocument;
use Crom\Search\SearchResult;
use Illuminate\Support\Collection;

interface SearchDriver
{
    /**
     * Replace or insert a document in the index for a site.
     *
     * @param  array<string, int>  $weights  field => weight (used by the local driver)
     */
    public function upsert(string $index, SearchDocument $document, array $weights = []): void;

    public function delete(string $index, string $site, string $id): void;

    /**
     * Remove every document for this index (optionally one site).
     */
    public function clear(string $index, ?string $site = null): void;

    /**
     * @param  array<string, int>  $fields  field => weight
     * @return Collection<int, SearchResult>
     */
    public function search(string $index, string $site, string $query, array $fields, int $limit = 100): Collection;
}
