<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Scheduling\PublishScheduled;
use Illuminate\Console\Command;

/**
 * Publish / unpublish entries whose schedule is due. Registered every minute;
 * also run manually or rely on the lazy front-end check when cron is unavailable.
 */
class PublishScheduledCommand extends Command
{
    protected $signature = 'crom:publish-scheduled';

    protected $description = 'Publish or unpublish entries whose publish_at / unpublish_at are due';

    public function handle(PublishScheduled $publisher): int
    {
        $result = $publisher->run();

        $this->info(sprintf(
            'Scheduled publishing finished (%d published, %d unpublished).',
            $result['published'],
            $result['unpublished'],
        ));

        return self::SUCCESS;
    }
}
