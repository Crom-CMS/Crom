<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Seo\Health\HealthScanner;
use Illuminate\Console\Command;

/**
 * Nightly / manual SEO health scan (`crom:seo:scan`).
 */
class SeoScanCommand extends Command
{
    protected $signature = 'crom:seo:scan
        {--site= : Limit to one site handle}
        {--chunk=25 : Inventory items per tick}';

    protected $description = 'Run a full SEO health scan (chunked; safe for shared hosting)';

    public function handle(HealthScanner $scanner): int
    {
        $site = $this->option('site');
        $site = is_string($site) && $site !== '' ? $site : null;
        $chunk = max(1, (int) $this->option('chunk'));

        $this->info('Starting SEO health scan…');
        $report = $scanner->runAll($site, $chunk);
        $open = collect($report['issues'] ?? [])->reject(
            fn ($issue) => in_array($issue['id'] ?? '', $report['ignored'] ?? [], true)
        )->count();

        $this->info(sprintf(
            'Done. %d open issue(s). Scores: %s',
            $open,
            json_encode($report['scores'] ?? [], JSON_UNESCAPED_SLASHES) ?: '{}'
        ));

        // Heartbeat so the CP can detect cron.
        @file_put_contents(storage_path('crom/scheduler-heartbeat'), (string) time());

        return self::SUCCESS;
    }
}
