<?php

declare(strict_types=1);

namespace Crom\Search\Drivers;

use Crom\Contracts\SearchDriver;
use Crom\Search\SearchDocument;
use Crom\Search\SearchResult;
use Crom\Search\Tokenizer;
use Crom\Support\Files;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Pure-PHP inverted index under storage/crom/search/{index}/{site}/.
 */
class LocalDriver implements SearchDriver
{
    public function __construct(
        private readonly string $path,
        private readonly Tokenizer $tokenizer = new Tokenizer,
    ) {}

    public function upsert(string $index, SearchDocument $document, array $weights = []): void
    {
        $store = $this->load($index, $document->site);
        if ($weights !== []) {
            $store['weights'] = $weights;
        }
        $store['docs'][$document->id] = $document->toArray();
        $store['inv'] = $this->rebuildInv($store['docs'], $store['weights'] ?? $weights);
        $this->write($index, $document->site, $store);
    }

    public function delete(string $index, string $site, string $id): void
    {
        $store = $this->load($index, $site);
        unset($store['docs'][$id]);
        $store['inv'] = $this->rebuildInv($store['docs'], $store['weights'] ?? []);
        $this->write($index, $site, $store);
    }

    public function clear(string $index, ?string $site = null): void
    {
        $base = $this->indexPath($index);

        if ($site !== null) {
            Files::delete($this->siteFile($index, $site));

            return;
        }

        if (is_dir($base)) {
            foreach (glob($base.'/*.json') ?: [] as $file) {
                Files::delete($file);
            }
        }
    }

    public function search(string $index, string $site, string $query, array $fields, int $limit = 100): Collection
    {
        $store = $this->load($index, $site);
        $store['weights'] = $fields;
        $tokens = $this->tokenizer->queryTokens($query, $this->lang());

        if ($tokens === [] || ($store['docs'] ?? []) === []) {
            return collect();
        }

        $scores = [];
        $inv = $store['inv'] ?? [];
        $terms = array_keys($inv);

        foreach ($tokens as $token) {
            $matched = [];

            foreach ($terms as $term) {
                $hit = $token['prefix']
                    ? str_starts_with($term, $token['token'])
                    : $term === $token['token'];

                if (! $hit && mb_strlen($token['raw'] ?? $token['token']) >= 5) {
                    $hit = $this->tokenizer->withinEditDistance($term, $token['token'], 1);
                }

                if ($hit) {
                    foreach ($inv[$term] as $docId => $weight) {
                        $matched[$docId] = ($matched[$docId] ?? 0) + $weight;
                    }
                }
            }

            if ($matched === []) {
                return collect();
            }

            if ($scores === []) {
                $scores = $matched;
            } else {
                $scores = array_intersect_key($scores, $matched);
                foreach ($scores as $docId => $score) {
                    $scores[$docId] = $score + $matched[$docId];
                }
            }
        }

        arsort($scores);

        $results = collect();

        foreach (array_slice($scores, 0, $limit, true) as $docId => $score) {
            $doc = $store['docs'][$docId] ?? null;

            if (! $doc) {
                continue;
            }

            $results->push(new SearchResult(
                $docId,
                (string) $doc['title'],
                $doc['url'] ?? null,
                $this->snippet($doc, $query),
                (float) $score,
                (string) ($doc['result_type'] ?? 'entry'),
                (string) ($doc['reference'] ?? $docId),
                $site,
            ));
        }

        return $results;
    }

    /**
     * @param  array<string, array>  $docs
     * @param  array<string, int>  $weights
     * @return array<string, array<string, float>>
     */
    private function rebuildInv(array $docs, array $weights): array
    {
        $inv = [];

        foreach ($docs as $id => $doc) {
            foreach ((array) ($doc['fields'] ?? []) as $field => $text) {
                $weight = (float) ($weights[$field] ?? 1);
                foreach ($this->tokenizer->tokenize((string) $text, $this->lang()) as $token) {
                    $inv[$token][$id] = ($inv[$token][$id] ?? 0) + $weight;
                }
            }
        }

        return $inv;
    }

    private function snippet(array $doc, string $query): HtmlString
    {
        $haystack = trim(implode(' ', array_filter([
            (string) ($doc['title'] ?? ''),
            (string) (($doc['fields']['excerpt'] ?? '') ?: ($doc['fields']['content'] ?? '')),
        ])));
        $haystack = preg_replace('/\s+/', ' ', strip_tags($haystack)) ?? '';
        $needle = trim($query);
        $pos = $needle === '' ? false : mb_stripos($haystack, $needle);
        $start = $pos === false ? 0 : max(0, $pos - 40);
        $slice = mb_substr($haystack, $start, 160);

        if ($start > 0) {
            $slice = '…'.$slice;
        }

        if (mb_strlen($haystack) > $start + 160) {
            $slice .= '…';
        }

        $escaped = e($slice);

        if ($needle !== '') {
            $escaped = preg_replace('/('.preg_quote(e($needle), '/').')/iu', '<mark>$1</mark>', $escaped) ?? $escaped;
        }

        return new HtmlString($escaped);
    }

    private function load(string $index, string $site): array
    {
        $file = $this->siteFile($index, $site);

        if (! is_file($file)) {
            return ['docs' => [], 'inv' => [], 'weights' => []];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data + ['docs' => [], 'inv' => [], 'weights' => []] : ['docs' => [], 'inv' => [], 'weights' => []];
    }

    private function write(string $index, string $site, array $store): void
    {
        Files::atomicWrite($this->siteFile($index, $site), json_encode($store, JSON_THROW_ON_ERROR));
    }

    private function siteFile(string $index, string $site): string
    {
        return $this->indexPath($index).'/'.Files::safeHandle($site).'.json';
    }

    private function indexPath(string $index): string
    {
        return rtrim($this->path, '/').'/'.Files::safeHandle($index);
    }

    private function lang(): string
    {
        $lang = (string) (app(\Crom\Sites\Sites::class)->current()->lang() ?? 'en');

        return str_starts_with(strtolower($lang), 'fr') ? 'fr' : 'en';
    }
}
