<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeFieldtypeCommand extends Command
{
    protected $signature = 'crom:make-fieldtype
        {name : Fieldtype class name (e.g. Rating)}
        {--addon= : Add-on root path (default: app)}
        {--handle= : Fieldtype handle}
        {--force : Overwrite}';

    protected $description = 'Scaffold a Crom fieldtype class and CP view';

    public function handle(): int
    {
        $name = Str::studly((string) $this->argument('name'));
        $handle = $this->option('handle') ?: Str::snake($name);
        $root = $this->option('addon') ?: base_path();
        $isAddon = (bool) $this->option('addon');
        $namespace = $isAddon ? $this->guessNamespace($root).'\\Fieldtypes' : 'App\\Crom\\Fieldtypes';
        $classPath = $isAddon
            ? $root.'/src/Fieldtypes/'.$name.'.php'
            : app_path('Crom/Fieldtypes/'.$name.'.php');
        $viewPath = $isAddon
            ? $root.'/resources/views/fieldtypes/'.$handle.'.blade.php'
            : resource_path('views/vendor/crom/fieldtypes/'.$handle.'.blade.php');
        $testPath = $isAddon
            ? $root.'/tests/Feature/Fieldtypes/'.$name.'Test.php'
            : base_path('tests/Feature/Crom/'.$name.'FieldtypeTest.php');

        if (is_file($classPath) && ! $this->option('force')) {
            $this->components->error("Already exists: {$classPath}");

            return self::FAILURE;
        }

        Files::atomicWrite($classPath, <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Crom\\Fieldtypes\\Fieldtype;

class {$name} extends Fieldtype
{
    protected static string \$handle = '{$handle}';

    public static function description(): string
    {
        return '{$name} field.';
    }

    public function augment(mixed \$value): mixed
    {
        return \$value;
    }
}

PHP);

        Files::atomicWrite($viewPath, <<<'BLADE'
@php($value = $field->value() ?? '')
<input type="text" class="input" wire:model="values.{{ $field->handle() }}" value="{{ $value }}">
BLADE);

        Files::atomicWrite($testPath, <<<PHP
<?php

declare(strict_types=1);

use {$namespace}\\{$name};

it('registers the {$handle} fieldtype handle', function () {
    expect({$name}::typeHandle())->toBe('{$handle}');
});

PHP);

        $this->components->info("Fieldtype [{$name}] created.");
        $this->line('Register it on your AddonServiceProvider::$fieldtypes (or Crom::fieldtype()).');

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
