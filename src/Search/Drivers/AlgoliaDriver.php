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
 * Opt-in Algolia driver (outbound HTTP only when configured).
 */
class AlgoliaDriver implements SearchDriver
{
    public function __construct(
        private readonly string $appId,
        private readonly string $apiKey,
    ) {}

    public function upsert(string $index, SearchDocument $document, array $weights = []): void
    {
        Http::withHeaders($this->headers())
            ->put($this->url($index).'/'.rawurlencode($document->id), [
                'objectID' => $document->id,
                'title' => $document->title,
                'url' => $document->url,
                'site' => $document->site,
                'result_type' => $document->resultType,
                'reference' => $document->reference,
                ...$document->fields,
            ])
            ->throw();
    }

    public function delete(string $index, string $site, string $id): void
    {
        Http::withHeaders($this->headers())->delete($this->url($index).'/'.rawurlencode($id));
    }

    public function clear(string $index, ?string $site = null): void
    {
        Http::withHeaders($this->headers())->post($this->url($index).'/clear');
    }

    public function search(string $index, string $site, string $query, array $fields, int $limit = 100): Collection
    {
        $response = Http::withHeaders($this->headers())
            ->post($this->url($index).'/query', [
                'query' => $query,
                'filters' => 'site:'.$site,
                'hitsPerPage' => $limit,
            ])
            ->throw()
            ->json();

        return collect($response['hits'] ?? [])->map(function (array $hit) use ($site, $query) {
            $snippet = e((string) ($hit['_snippetResult']['content']['value'] ?? $hit['title'] ?? ''));
            if ($query !== '') {
                $snippet = preg_replace('/('.preg_quote(e($query), '/').')/iu', '<mark>$1</mark>', strip_tags($snippet)) ?? $snippet;
            }

            return new SearchResult(
                (string) ($hit['objectID'] ?? $hit['id'] ?? ''),
                (string) ($hit['title'] ?? ''),
                $hit['url'] ?? null,
                new HtmlString($snippet),
                (float) ($hit['_rankingInfo']['userScore'] ?? 1),
                (string) ($hit['result_type'] ?? 'entry'),
                (string) ($hit['reference'] ?? $hit['objectID'] ?? ''),
                (string) ($hit['site'] ?? $site),
            );
        });
    }

    private function url(string $index): string
    {
        return sprintf('https://%s-dsn.algolia.net/1/indexes/%s', $this->appId, rawurlencode($index));
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'X-Algolia-Application-Id' => $this->appId,
            'X-Algolia-API-Key' => $this->apiKey,
            'Content-Type' => 'application/json',
        ];
    }
}
