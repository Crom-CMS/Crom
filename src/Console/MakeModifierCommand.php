<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeModifierCommand extends Command
{
    protected $signature = 'crom:make-modifier
        {name : Modifier name (e.g. reverse)}
        {--addon= : Add-on root path}
        {--force : Overwrite}';

    protected $description = 'Scaffold a Crom template modifier';

    public function handle(): int
    {
        $raw = (string) $this->argument('name');
        $name = Str::studly($raw);
        $handle = Str::snake($raw);
        $root = $this->option('addon') ?: base_path();
        $isAddon = (bool) $this->option('addon');
        $namespace = $isAddon ? $this->guessNamespace($root).'\\Modifiers' : 'App\\Crom\\Modifiers';
        $classPath = $isAddon ? $root.'/src/Modifiers/'.$name.'Modifier.php' : app_path('Crom/Modifiers/'.$name.'Modifier.php');
        $testPath = $isAddon ? $root.'/tests/Feature/Modifiers/'.$name.'ModifierTest.php' : base_path('tests/Feature/Crom/'.$name.'ModifierTest.php');

        if (is_file($classPath) && ! $this->option('force')) {
            $this->components->error("Already exists: {$classPath}");

            return self::FAILURE;
        }

        Files::atomicWrite($classPath, <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

class {$name}Modifier
{
    public function __invoke(mixed \$value, array \$arguments = []): mixed
    {
        return \$value;
    }
}

PHP);

        Files::atomicWrite($testPath, <<<PHP
<?php

declare(strict_types=1);

use {$namespace}\\{$name}Modifier;

it('runs the {$handle} modifier', function () {
    expect((new {$name}Modifier)('ok'))->toBe('ok');
});

PHP);

        $this->components->info("Modifier [{$handle}] created. Register in \$modifiers as '{$handle}' => fn (\$v, \$a = []) => (new {$namespace}\\{$name}Modifier)(\$v, \$a).");

        return self::SUCCESS;
    }

    private function guessNamespace(string $root): string
    {
        $composer = $root.'/composer.json';
        if (is_file($composer)) {
            $json = json_decode((string) file_get_contents($composer), true);
            $psr = $json['autoload']['psr-4'] ?? [];
            if (is_array($psr) && $psr !== []) {
                return rtrim((string) array_key_first($psr), '\\');
            }
        }

        return 'Addon';
    }
}
