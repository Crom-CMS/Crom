<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Support\Files;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Scaffold a full Crom add-on package under packages/.
 */
class MakeAddonCommand extends Command
{
    protected $signature = 'crom:make-addon
        {name : Composer package name (vendor/name)}
        {--path= : Output directory (default packages/{name})}
        {--force : Overwrite existing files}';

    protected $description = 'Scaffold a Crom add-on package with provider, tests and extra.crom';

    public function handle(): int
    {
        $name = (string) $this->argument('name');
        if (! preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9]([_.-]?[a-z0-9]+)*$#', $name)) {
            $this->components->error('Name must look like vendor/package.');

            return self::FAILURE;
        }

        [$vendor, $package] = explode('/', $name, 2);
        $studly = Str::studly(str_replace(['-', '_'], ' ', $package));
        $namespace = Str::studly($vendor).'\\'.$studly;
        $handle = Str::slug($package, '_');
        $dir = $this->option('path') ?: base_path('packages/'.str_replace('/', '-', $name));

        if (is_dir($dir) && ! $this->option('force') && is_file($dir.'/composer.json')) {
            $this->components->error("Directory [{$dir}] already exists. Use --force to overwrite.");

            return self::FAILURE;
        }

        $provider = $namespace.'\\'.$studly.'ServiceProvider';
        $replacements = [
            '{{ package }}' => $name,
            '{{ namespace }}' => $namespace,
            '{{ studly }}' => $studly,
            '{{ handle }}' => $handle,
            '{{ provider }}' => $provider,
            '{{ title }}' => Str::headline($package),
        ];

        $files = [
            'composer.json' => $this->composerJson($replacements),
            'README.md' => $this->readme($replacements),
            'src/'.$studly.'ServiceProvider.php' => $this->provider($replacements),
            'resources/dist/.gitkeep' => '',
            'resources/blueprints/settings.yaml' => "title: {$replacements['{{ title }}']} settings\nfields:\n  - handle: enabled\n    field:\n      type: toggle\n      display: Enabled\n",
            'tests/TestCase.php' => $this->testCase($replacements),
            'tests/Feature/AddonTest.php' => $this->testStub($replacements),
            'tests/Pest.php' => "<?php\n\nuses({$replacements['{{ namespace }}']}\\Tests\\TestCase::class)->in('Feature');\n",
            'phpunit.xml' => $this->phpunit(),
        ];

        foreach ($files as $relative => $contents) {
            $path = $dir.'/'.$relative;
            if (is_file($path) && ! $this->option('force')) {
                continue;
            }
            Files::atomicWrite($path, $contents);
            $this->line('  '.$relative);
        }

        $this->newLine();
        $this->components->info("Add-on scaffolded at {$dir}");
        $this->line('Add a Composer path repository and require '.$name.':');
        $this->line('  composer config repositories.'.Str::slug($package).' path '.str_replace(base_path().'/', '', $dir));
        $this->line('  composer require '.$name.':@dev');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $r
     */
    private function composerJson(array $r): string
    {
        $payload = [
            'name' => $r['{{ package }}'],
            'description' => $r['{{ title }}'].' Crom add-on.',
            'type' => 'library',
            'license' => 'MIT',
            'require' => [
                'php' => '^8.2',
                'crom/crom' => '*',
            ],
            'autoload' => [
                'psr-4' => [
                    $r['{{ namespace }}'].'\\' => 'src/',
                ],
            ],
            'autoload-dev' => [
                'psr-4' => [
                    $r['{{ namespace }}'].'\\Tests\\' => 'tests/',
                ],
            ],
            'require-dev' => [
                'orchestra/testbench' => '^9.0|^10.0',
                'pestphp/pest' => '^3.0',
            ],
            'extra' => [
                'crom' => [
                    'name' => $r['{{ title }}'],
                    'description' => $r['{{ title }}'].' add-on.',
                    'version' => '0.1.0',
                    'handle' => $r['{{ handle }}'],
                    'provider' => $r['{{ provider }}'],
                    'settings' => 'resources/blueprints/settings.yaml',
                    'crom' => '^1.0',
                ],
                'laravel' => [
                    'providers' => [],
                ],
            ],
        ];

        return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    /**
     * @param  array<string, string>  $r
     */
    private function provider(array $r): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace {$r['{{ namespace }}']};

use Crom\\Addon\\AddonServiceProvider;

class {$r['{{ studly }}']}ServiceProvider extends AddonServiceProvider
{
    protected array \$fieldtypes = [];

    protected array \$tags = [];

    protected array \$modifiers = [];

    protected array \$widgets = [];

    protected array \$permissions = [];

    protected array \$scripts = [];

    protected array \$stylesheets = [];

    protected array \$nav = [];

    protected array \$listeners = [];

    protected array \$commands = [];

    protected ?string \$blueprints = 'resources/blueprints/settings.yaml';
}

PHP;
    }

    /**
     * @param  array<string, string>  $r
     */
    private function readme(array $r): string
    {
        return "# {$r['{{ title }}']}\n\nCrom add-on scaffolded with `crom:make-addon`.\n\nAdd a Composer path repository pointing at this package, then `composer require {$r['{{ package }}']}:@dev`.\n";
    }

    /**
     * @param  array<string, string>  $r
     */
    private function testCase(array $r): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace {$r['{{ namespace }}']}\\Tests;

use Orchestra\\Testbench\\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders(\$app): array
    {
        return [
            \\Crom\\CromServiceProvider::class,
        ];
    }
}

PHP;
    }

    /**
     * @param  array<string, string>  $r
     */
    private function testStub(array $r): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

use {$r['{{ provider }}']};

it('boots the add-on service provider class', function () {
    expect(class_exists({$r['{{ studly }}']}ServiceProvider::class))->toBeTrue()
        ->and(is_subclass_of({$r['{{ studly }}']}ServiceProvider::class, \\Crom\\Addon\\AddonServiceProvider::class))->toBeTrue();
});

PHP;
    }

    private function phpunit(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" bootstrap="vendor/autoload.php" colors="true">
    <testsuites>
        <testsuite name="Addon">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
</phpunit>
XML;
    }
}
