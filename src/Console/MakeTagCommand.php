<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeTagCommand extends Command
{
    protected $signature = 'crom:make-tag
        {name : Tag class / name (e.g. Weather)}
        {--addon= : Add-on root path}
        {--force : Overwrite}';

    protected $description = 'Scaffold a Crom template tag';

    public function handle(): int
    {
        $name = Str::studly((string) $this->argument('name'));
        $tag = Str::snake($name);
        $root = $this->option('addon') ?: base_path();
        $isAddon = (bool) $this->option('addon');
        $namespace = $isAddon ? $this->guessNamespace($root).'\\Tags' : 'App\\Crom\\Tags';
        $classPath = $isAddon ? $root.'/src/Tags/'.$name.'Tag.php' : app_path('Crom/Tags/'.$name.'Tag.php');
        $testPath = $isAddon ? $root.'/tests/Feature/Tags/'.$name.'TagTest.php' : base_path('tests/Feature/Crom/'.$name.'TagTest.php');

        if (is_file($classPath) && ! $this->option('force')) {
            $this->components->error("Already exists: {$classPath}");

            return self::FAILURE;
        }

        Files::atomicWrite($classPath, <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Crom\\Templates\\TagCall;

class {$name}Tag
{
    public function __invoke(TagCall \$tag): string
    {
        return (string) \$tag->param('value', '{$tag}');
    }
}

PHP);

        Files::atomicWrite($testPath, <<<PHP
<?php

declare(strict_types=1);

use {$namespace}\\{$name}Tag;

it('invokes the {$tag} tag', function () {
    expect(is_callable(new {$name}Tag))->toBeTrue();
});

PHP);

        $this->components->info("Tag [{$tag}] created. Register as '{$tag}' => {$namespace}\\{$name}Tag::class.");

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
