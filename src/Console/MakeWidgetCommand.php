<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeWidgetCommand extends Command
{
    protected $signature = 'crom:make-widget
        {name : Widget handle / title (e.g. stats)}
        {--addon= : Add-on root path}
        {--force : Overwrite}';

    protected $description = 'Scaffold a Crom CP dashboard widget view';

    public function handle(): int
    {
        $raw = (string) $this->argument('name');
        $handle = Str::snake($raw);
        $title = Str::headline($raw);
        $root = $this->option('addon') ?: base_path();
        $isAddon = (bool) $this->option('addon');
        $viewPath = $isAddon
            ? $root.'/resources/views/widgets/'.$handle.'.blade.php'
            : resource_path('views/crom/widgets/'.$handle.'.blade.php');
        $testPath = $isAddon
            ? $root.'/tests/Feature/Widgets/'.$handle.'WidgetTest.php'
            : base_path('tests/Feature/Crom/'.$handle.'WidgetTest.php');

        if (is_file($viewPath) && ! $this->option('force')) {
            $this->components->error("Already exists: {$viewPath}");

            return self::FAILURE;
        }

        Files::atomicWrite($viewPath, "<p>{$title} widget</p>\n");
        Files::atomicWrite($testPath, <<<PHP
<?php

declare(strict_types=1);

it('has a {$handle} widget view', function () {
    expect(is_file('{$viewPath}'))->toBeTrue();
});

PHP);

        $nsView = $isAddon ? 'your-addon-views::widgets.'.$handle : 'crom.widgets.'.$handle;
        $this->components->info("Widget [{$handle}] created.");
        $this->line("Register on \$widgets: '{$handle}' => ['title' => '{$title}', 'view' => '{$nsView}'].");

        return self::SUCCESS;
    }
}
