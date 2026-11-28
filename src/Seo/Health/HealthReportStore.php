<?php

declare(strict_types=1);

namespace Crom\Seo\Health;

use Crom\Support\Files;

/**
 * Persists SEO health scan state + results at storage/crom/seo-report.json.
 */
final class HealthReportStore
{
    public function __construct(private readonly string $path) {}

    /**
     * @return array{
     *     status: string,
     *     started_at: ?string,
     *     finished_at: ?string,
     *     cursor: int,
     *     total: int,
     *     site: ?string,
     *     inventory: list<array{type: string, site: string, id: string, meta: array}>,
     *     issues: list<array>,
     *     ignored: list<string>,
     *     scores: array<string, int>,
     *     checks_done: list<string>,
     * }
     */
    public function get(): array
    {
        $defaults = [
            'status' => 'idle',
            'started_at' => null,
            'finished_at' => null,
            'cursor' => 0,
            'total' => 0,
            'site' => null,
            'inventory' => [],
            'issues' => [],
            'ignored' => [],
            'scores' => [],
            'checks_done' => [],
        ];

        if (! is_file($this->path)) {
            return $defaults;
        }

        $data = json_decode((string) file_get_contents($this->path), true);
        if (! is_array($data)) {
            return $defaults;
        }

        return array_merge($defaults, $data);
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public function put(array $patch): array
    {
        $current = $this->get();
        $merged = array_merge($current, $patch);
        Files::atomicWrite($this->path, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $merged;
    }

    public function ignore(string $issueId): void
    {
        $report = $this->get();
        $ignored = $report['ignored'];
        if (! in_array($issueId, $ignored, true)) {
            $ignored[] = $issueId;
        }
        $this->put(['ignored' => array_values($ignored)]);
    }

    public function unignore(string $issueId): void
    {
        $report = $this->get();
        $this->put([
            'ignored' => array_values(array_filter($report['ignored'], fn ($id) => $id !== $issueId)),
        ]);
    }

    /**
     * @param  list<HealthIssue>  $issues
     * @return array<string, int> site => score 0–100
     */
    public function scoreSites(array $issues, array $ignored): array
    {
        $bySite = [];
        foreach ($issues as $issue) {
            if (in_array($issue->id, $ignored, true)) {
                continue;
            }
            $bySite[$issue->site][] = $issue;
        }

        $scores = [];
        foreach ($bySite as $site => $siteIssues) {
            $penalty = 0;
            foreach ($siteIssues as $issue) {
                $penalty += match ($issue->severity) {
                    HealthIssue::SEVERITY_ERROR => 8,
                    HealthIssue::SEVERITY_WARNING => 4,
                    default => 1,
                };
            }
            $scores[$site] = max(0, 100 - $penalty);
        }

        return $scores;
    }
}
