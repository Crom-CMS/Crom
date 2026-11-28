<?php

declare(strict_types=1);

namespace Crom\Search\Drivers;

use Crom\Contracts\SearchDriver;
use Crom\Search\SearchDocument;
use Crom\Search\SearchResult;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;

/**
 * Opt-in Meilisearch driver (outbound HTTP only when configured).
 */
class MeilisearchDriver implements SearchDriver
{
    public function __construct(
        private readonly string $host,
        private readonly string $key,
    ) {}

    public function upsert(string $index, SearchDocument $document, array $weights = []): void
    {
        Http::withToken($this->key)
            ->post(rtrim($this->host, '/').'/indexes/'.rawurlencode($index).'/documents', [[
                'id' => $document->id,
                'title' => $document->title,
                'url' => $document->url,
                'site' => $document->site,
                'result_type' => $document->resultType,
                'reference' => $document->reference,
                ...$document->fields,
            ]])
            ->throw();
    }

    public function delete(string $index, string $site, string $id): void
    {
        Http::withToken($this->key)
            ->delete(rtrim($this->host, '/').'/indexes/'.rawurlencode($index).'/documents/'.rawurlencode($id));
    }

    public function clear(string $index, ?string $site = null): void
    {
        Http::withToken($this->key)
            ->delete(rtrim($this->host, '/').'/indexes/'.rawurlencode($index).'/documents');
    }

    public function search(string $index, string $site, string $query, array $fields, int $limit = 100): Collection
    {
        $response = Http::withToken($this->key)
            ->post(rtrim($this->host, '/').'/indexes/'.rawurlencode($index).'/search', [
                'q' => $query,
                'filter' => 'site = "'.$site.'"',
                'limit' => $limit,
                'attributesToHighlight' => ['title', 'content', 'excerpt'],
            ])
            ->throw()
            ->json();

        return collect($response['hits'] ?? [])->map(function (array $hit) use ($site) {
            $snippet = (string) ($hit['_formatted']['content'] ?? $hit['_formatted']['excerpt'] ?? $hit['title'] ?? '');
            $snippet = str_replace(['<em>', '</em>'], ['<mark>', '</mark>'], $snippet);

            return new SearchResult(
                (string) ($hit['id'] ?? ''),
                (string) ($hit['title'] ?? ''),
                $hit['url'] ?? null,
                new HtmlString($snippet),
                (float) ($hit['_rankingScore'] ?? 1),
                (string) ($hit['result_type'] ?? 'entry'),
                (string) ($hit['reference'] ?? $hit['id'] ?? ''),
                (string) ($hit['site'] ?? $site),
            );
        });
    }
}
