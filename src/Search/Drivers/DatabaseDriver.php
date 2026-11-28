<?php

declare(strict_types=1);

namespace Crom\Search\Drivers;

use Crom\Contracts\SearchDriver;
use Crom\Search\SearchDocument;
use Crom\Search\SearchResult;
use Crom\Search\Tokenizer;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * crom_search table. MySQL FULLTEXT when available, otherwise LIKE scoring (SQLite).
 */
class DatabaseDriver implements SearchDriver
{
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly Tokenizer $tokenizer = new Tokenizer,
    ) {}

    public function upsert(string $index, SearchDocument $document, array $weights = []): void
    {
        $body = implode("\n", array_values($document->fields));

        $this->connection->table('crom_search')->updateOrInsert(
            ['index_name' => $index, 'site' => $document->site, 'id' => $document->id],
            [
                'result_type' => $document->resultType,
                'reference' => $document->reference,
                'title' => $document->title,
                'url' => $document->url,
                'body' => $body,
                'fields' => json_encode($document->fields),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    public function delete(string $index, string $site, string $id): void
    {
        $this->connection->table('crom_search')
            ->where('index_name', $index)
            ->where('site', $site)
            ->where('id', $id)
            ->delete();
    }

    public function clear(string $index, ?string $site = null): void
    {
        $q = $this->connection->table('crom_search')->where('index_name', $index);

        if ($site !== null) {
            $q->where('site', $site);
        }

        $q->delete();
    }

    public function search(string $index, string $site, string $query, array $fields, int $limit = 100): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        $driver = $this->connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return $this->fulltext($index, $site, $query, $fields, $limit);
        }

        return $this->likeScore($index, $site, $query, $fields, $limit);
    }

    private function fulltext(string $index, string $site, string $query, array $fields, int $limit): Collection
    {
        try {
            $rows = $this->connection->select(
                'select *, match(title, body) against (? in boolean mode) as score
                 from crom_search
                 where index_name = ? and site = ?
                 and match(title, body) against (? in boolean mode)
                 order by score desc
                 limit ?',
                [$query.'*', $index, $site, $query.'*', $limit],
            );
        } catch (\Throwable) {
            return $this->likeScore($index, $site, $query, $fields, $limit);
        }

        return collect($rows)->map(fn ($row) => $this->hydrate($row, $query, (float) $row->score));
    }

    private function likeScore(string $index, string $site, string $query, array $fields, int $limit): Collection
    {
        $tokens = $this->tokenizer->queryTokens($query);
        $rows = $this->connection->table('crom_search')
            ->where('index_name', $index)
            ->where('site', $site)
            ->get();

        $scored = [];

        foreach ($rows as $row) {
            $text = mb_strtolower(($row->title ?? '').' '.($row->body ?? ''));
            $score = 0.0;
            $ok = true;

            foreach ($tokens as $token) {
                $needle = $token['token'];
                $found = $token['prefix']
                    ? (bool) preg_match('/\b'.preg_quote($needle, '/').'/u', $text)
                    : str_contains($text, $needle);

                if (! $found && mb_strlen($token['raw'] ?? $needle) >= 5) {
                    foreach (preg_split('/\s+/', $text) ?: [] as $word) {
                        if ($this->tokenizer->withinEditDistance($word, $needle, 1)) {
                            $found = true;
                            break;
                        }
                    }
                }

                if (! $found) {
                    $ok = false;
                    break;
                }

                $fieldData = (array) json_decode((string) $row->fields, true);
                foreach ($fields as $field => $weight) {
                    $value = mb_strtolower((string) ($fieldData[$field] ?? ''));
                    if ($value !== '' && str_contains($value, $needle)) {
                        $score += (float) $weight;
                    }
                }

                if (str_contains(mb_strtolower((string) $row->title), $needle)) {
                    $score += (float) ($fields['title'] ?? 10);
                }
            }

            if ($ok && $score > 0) {
                $scored[] = [$row, $score];
            }
        }

        usort($scored, fn ($a, $b) => $b[1] <=> $a[1]);

        return collect(array_slice($scored, 0, $limit))
            ->map(fn ($pair) => $this->hydrate($pair[0], $query, $pair[1]));
    }

    private function hydrate(object $row, string $query, float $score): SearchResult
    {
        $haystack = preg_replace('/\s+/', ' ', strip_tags((string) ($row->title.' '.$row->body))) ?? '';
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

        return new SearchResult(
            $row->id,
            (string) $row->title,
            $row->url,
            new HtmlString($escaped),
            $score,
            (string) $row->result_type,
            (string) $row->reference,
            (string) $row->site,
        );
    }
}
