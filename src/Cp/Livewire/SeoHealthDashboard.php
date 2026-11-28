<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Seo\Health\HealthReportStore;
use Crom\Seo\Health\HealthScanner;
use Crom\Sites\Sites;
use Illuminate\Contracts\View\View;

/**
 * CP Tools → SEO health: start/resume chunked scans, ignore issues, show scores.
 */
class SeoHealthDashboard extends CpComponent
{
    public string $site = '';

    public int $chunkSize = 8;

    public function mount(): void
    {
        $this->authorizeAbility('seo.health.view');
        $this->site = app(Sites::class)->current()->handle();
    }

    public function startScan(): void
    {
        $this->authorizeAbility('seo.health.view');
        app(HealthScanner::class)->tick($this->site !== '' ? $this->site : null, $this->chunkSize, restart: true);
    }

    public function continueScan(): void
    {
        $this->authorizeAbility('seo.health.view');
        app(HealthScanner::class)->tick($this->site !== '' ? $this->site : null, $this->chunkSize, restart: false);
    }

    public function ignoreIssue(string $id): void
    {
        $this->authorizeAbility('seo.health.view');
        app(HealthReportStore::class)->ignore($id);
        $this->rescore();
    }

    public function unignoreIssue(string $id): void
    {
        $this->authorizeAbility('seo.health.view');
        app(HealthReportStore::class)->unignore($id);
        $this->rescore();
    }

    public function render(): View
    {
        $report = app(HealthReportStore::class)->get();
        $ignored = $report['ignored'];
        $issues = collect($report['issues'])
            ->reject(fn ($issue) => in_array($issue['id'] ?? '', $ignored, true))
            ->values()
            ->all();
        $ignoredIssues = collect($report['issues'])
            ->filter(fn ($issue) => in_array($issue['id'] ?? '', $ignored, true))
            ->values()
            ->all();

        $progress = $report['total'] > 0
            ? (int) round(min(100, ($report['cursor'] / max(1, $report['total'])) * 100))
            : ($report['status'] === 'done' ? 100 : 0);

        $siteOptions = [];
        foreach (app(Sites::class)->all() as $site) {
            $siteOptions[] = ['handle' => $site->handle(), 'name' => $site->name()];
        }

        return view('crom::cp.livewire.seo-health', [
            'report' => $report,
            'issues' => $issues,
            'ignoredIssues' => $ignoredIssues,
            'progress' => $progress,
            'siteOptions' => $siteOptions,
            'cronDetected' => $this->cronDetected(),
        ]);
    }

    private function rescore(): void
    {
        $store = app(HealthReportStore::class);
        $report = $store->get();
        $issues = array_map(
            fn ($row) => \Crom\Seo\Health\HealthIssue::fromArray($row),
            $report['issues'],
        );
        $store->put(['scores' => $store->scoreSites($issues, $report['ignored'])]);
    }

    private function cronDetected(): bool
    {
        $heartbeat = storage_path('crom/scheduler-heartbeat');

        if (! is_file($heartbeat)) {
            return false;
        }

        return filemtime($heartbeat) > time() - 120;
    }
}
