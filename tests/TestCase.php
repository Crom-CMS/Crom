<?php

declare(strict_types=1);

namespace Crom\Tests;

use Crom\CromServiceProvider;
use Crom\Facades\Crom;
use Illuminate\Support\Facades\File;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base test case: boots a Laravel app with Crom and an isolated content directory.
 */
abstract class TestCase extends Orchestra
{
    protected string $sandbox;

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            CromServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return ['Crom' => Crom::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->sandbox = sys_get_temp_dir().'/crom-tests/'.uniqid('', true);
        File::ensureDirectoryExists($this->sandbox);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('cache.default', 'array');

        // Default: SQLite in-memory (`testing`). Override with DB_CONNECTION=mysql for MySQL runs:
        // DB_CONNECTION=mysql DB_DATABASE=crom_test DB_USERNAME=root DB_PASSWORD= vendor/bin/pest
        $driver = getenv('DB_CONNECTION') ?: 'testing';
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $app['config']->set('database.default', 'mysql');
            $app['config']->set('database.connections.mysql', [
                'driver' => 'mysql',
                'host' => getenv('DB_HOST') ?: '127.0.0.1',
                'port' => getenv('DB_PORT') ?: '3306',
                'database' => getenv('DB_DATABASE') ?: 'crom_test',
                'username' => getenv('DB_USERNAME') ?: 'root',
                'password' => getenv('DB_PASSWORD') !== false ? (string) getenv('DB_PASSWORD') : '',
                'unix_socket' => getenv('DB_SOCKET') ?: '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ]);
        } else {
            $app['config']->set('database.default', 'testing');
        }
        $app['config']->set('crom.storage.default', 'file');
        $app['config']->set('crom.storage.entries', null);
        $app['config']->set('crom.storage.terms', null);
        $app['config']->set('crom.storage.users', null);
        $app['config']->set('crom.storage.submissions', null);
        $app['config']->set('crom.paths.content', $this->sandbox.'/content');
        $app['config']->set('crom.paths.submissions', $this->sandbox.'/submissions');
        $app['config']->set('crom.paths.blueprints', $this->sandbox.'/blueprints');
        $app['config']->set('crom.paths.fieldsets', $this->sandbox.'/fieldsets');
        $app['config']->set('crom.templates.cache_path', $this->sandbox.'/template-cache');
        $app['config']->set('crom.seo.not_found_log', $this->sandbox.'/not-found.yaml');
        $app['config']->set('crom.seo.og_cache_path', $this->sandbox.'/og');
        $app['config']->set('crom.seo.health.report_path', $this->sandbox.'/seo-report.json');
        $app['config']->set('crom.images.cache_path', $this->sandbox.'/img-cache');
        $app['config']->set('crom.paths.preferences', $this->sandbox.'/preferences');
        $app['config']->set('crom.paths.revisions', $this->sandbox.'/revisions');
        $app['config']->set('crom.paths.search', $this->sandbox.'/search');
        $app['config']->set('crom.paths.api_tokens', $this->sandbox.'/api-tokens');
        $app['config']->set('crom.search.indexes', []);
        $app['config']->set('crom.api.enabled', false);
        $app['config']->set('crom.graphql.enabled', false);
        $app['config']->set('crom.graphql.write', false);
        $app['config']->set('crom.static_caching.strategy', null);
        $app['config']->set('crom.static_caching.path', $this->sandbox.'/static');
        $app['config']->set('crom.git.enabled', false);
        $app['config']->set('crom.git.path', $this->sandbox.'/git-repo');
        $app['config']->set('crom.git.log_path', $this->sandbox.'/git-log.json');
        $app['config']->set('crom.git.lock_path', $this->sandbox.'/git.lock');
        $app['config']->set('crom.git.auto_commit', true);
        $app['config']->set('crom.git.auto_push', false);
        $app['config']->set('crom.jobs.path', $this->sandbox.'/jobs');
        $app['config']->set('crom.jobs.chunk_seconds', 30);
        $app['config']->set('crom.backups.enabled', true);
        $app['config']->set('crom.backups.path', $this->sandbox.'/backups');
        $app['config']->set('crom.backups.retention', 3);
        $app['config']->set('crom.backups.include_assets', false);
        $app['config']->set('crom.backups.schedule', 'off');
        $app['config']->set('crom.forms.spam.min_seconds', 0);
        $app['config']->set('filesystems.disks.public', [
            'driver' => 'local',
            'root' => $this->sandbox.'/public-disk',
            'url' => 'http://localhost/storage',
            'visibility' => 'public',
        ]);
        $app['config']->set('view.paths', [$this->sandbox.'/views']);
        File::ensureDirectoryExists($this->sandbox.'/views');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }
}
