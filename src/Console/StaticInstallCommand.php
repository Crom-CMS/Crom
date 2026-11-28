<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\StaticCaching\HtaccessInstaller;
use Illuminate\Console\Command;

class StaticInstallCommand extends Command
{
    protected $signature = 'crom:static:install {--path= : Path to .htaccess (default public/.htaccess)}';

    protected $description = 'Install the Crom static cache rewrite block into public/.htaccess (idempotent)';

    public function handle(HtaccessInstaller $installer): int
    {
        $path = $this->option('path') ?: null;
        $result = $installer->install(is_string($path) && $path !== '' ? $path : null);

        $this->info('Static cache .htaccess block '.$result['action'].' at '.$result['path']);
        $this->newLine();
        $this->line('Nginx equivalent:');
        $this->line($result['nginx']);

        return self::SUCCESS;
    }
}
