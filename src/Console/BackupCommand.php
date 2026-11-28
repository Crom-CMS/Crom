<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Backup\BackupManager;
use Crom\Scheduling\SchedulerHeartbeat;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'crom:backup
        {action=create : create, list, prune, or restore}
        {--name= : Backup filename for restore/delete}
        {--label= : Optional label for create}';

    protected $description = 'Create, list, prune or restore Crom backups';

    public function handle(BackupManager $backups): int
    {
        return match ((string) $this->argument('action')) {
            'list' => $this->listBackups($backups),
            'prune' => $this->prune($backups),
            'restore' => $this->restore($backups),
            default => $this->create($backups),
        };
    }

    private function create(BackupManager $backups): int
    {
        SchedulerHeartbeat::touch();
        $path = $backups->create($this->option('label') ? (string) $this->option('label') : null);
        $this->info('Created '.$path);

        return self::SUCCESS;
    }

    private function listBackups(BackupManager $backups): int
    {
        foreach ($backups->list() as $file) {
            $this->line($file['name'].'  '.number_format($file['size'] / 1024, 1).' KB');
        }

        return self::SUCCESS;
    }

    private function prune(BackupManager $backups): int
    {
        $n = $backups->prune();
        $this->info("Removed {$n} old backup(s).");

        return self::SUCCESS;
    }

    private function restore(BackupManager $backups): int
    {
        $name = (string) $this->option('name');
        if ($name === '') {
            $this->error('--name is required for restore');

            return self::FAILURE;
        }
        $backups->restore($name);
        $this->info('Restored '.$name);

        return self::SUCCESS;
    }
}
