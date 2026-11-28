<?php

declare(strict_types=1);

namespace Crom\Doctor;

use Crom\Crom;
use Crom\Git\GitEnvironment;
use Crom\Scheduling\SchedulerHeartbeat;
use Crom\Search\SearchManager;
use Crom\StaticCaching\HtaccessInstaller;
use Crom\StaticCaching\StaticCache;
use Crom\Stores\Drivers;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site health checks for crom:doctor and CP Tools → Health.
 */
final class Doctor
{
    /**
     * @return list<CheckResult>
     */
    public function run(): array
    {
        return [
            $this->phpVersion(),
            ...$this->extensions(),
            $this->writableContent(),
            $this->writableStorage(),
            $this->storageLink(),
            $this->appDebug(),
            $this->appEnv(),
            $this->appUrl(),
            $this->https(),
            $this->cacheState(),
            $this->scheduler(),
            $this->procOpen(),
            $this->diskSpace(),
            $this->mail(),
            $this->storageDrivers(),
            $this->database(),
            $this->searchFreshness(),
            $this->staticCache(),
            $this->corsOverlap(),
            $this->maintenance(),
            $this->phpLimits(),
            $this->documentRoot(),
            $this->envNotPublic(),
            $this->zipExtension(),
        ];
    }

    /**
     * @return array{ok: bool, failed: int, warned: int, checks: list<array<string, mixed>>}
     */
    public function report(): array
    {
        $checks = $this->run();
        $failed = count(array_filter($checks, fn (CheckResult $c) => $c->status === CheckResult::FAIL));
        $warned = count(array_filter($checks, fn (CheckResult $c) => $c->status === CheckResult::WARN));

        return [
            'ok' => $failed === 0,
            'failed' => $failed,
            'warned' => $warned,
            'crom' => Crom::VERSION,
            'checks' => array_map(fn (CheckResult $c) => $c->toArray(), $checks),
        ];
    }

    private function phpVersion(): CheckResult
    {
        $ok = version_compare(PHP_VERSION, '8.2.0', '>=');

        return new CheckResult(
            'php_version',
            'PHP version',
            $ok ? CheckResult::PASS : CheckResult::FAIL,
            'PHP '.PHP_VERSION,
            $ok ? null : 'Upgrade to PHP 8.2 or newer.',
        );
    }

    /**
     * @return list<CheckResult>
     */
    private function extensions(): array
    {
        $needed = ['gd', 'fileinfo', 'mbstring', 'zip', 'intl'];
        $out = [];
        foreach ($needed as $ext) {
            $loaded = extension_loaded($ext);
            $out[] = new CheckResult(
                'ext_'.$ext,
                'Extension '.$ext,
                $loaded ? CheckResult::PASS : ($ext === 'zip' || $ext === 'intl' ? CheckResult::WARN : CheckResult::FAIL),
                $loaded ? 'Loaded' : 'Missing',
                $loaded ? null : 'Enable the '.$ext.' PHP extension.',
            );
        }

        $pdo = extension_loaded('pdo') && (
            extension_loaded('pdo_mysql')
            || extension_loaded('pdo_sqlite')
            || extension_loaded('pdo_pgsql')
        );
        $out[] = new CheckResult(
            'ext_pdo',
            'PDO driver',
            $pdo ? CheckResult::PASS : CheckResult::WARN,
            $pdo ? 'Available' : 'No pdo_mysql / pdo_sqlite / pdo_pgsql',
            $pdo ? null : 'Enable a PDO driver if you use the database storage driver.',
        );

        return $out;
    }

    private function writableContent(): CheckResult
    {
        $path = (string) config('crom.paths.content');
        $ok = is_dir($path) ? is_writable($path) : is_writable(dirname($path));

        return new CheckResult(
            'writable_content',
            'Content path writable',
            $ok ? CheckResult::PASS : CheckResult::FAIL,
            $path,
            $ok ? null : 'Make the content directory writable by the web user.',
        );
    }

    private function writableStorage(): CheckResult
    {
        $path = storage_path();
        $ok = is_writable($path);

        return new CheckResult(
            'writable_storage',
            'Storage path writable',
            $ok ? CheckResult::PASS : CheckResult::FAIL,
            $path,
            $ok ? null : 'Make storage/ writable (and storage/crom for jobs/backups).',
        );
    }

    private function storageLink(): CheckResult
    {
        $link = public_path('storage');
        $ok = is_link($link) || (is_dir($link) && ! is_link($link));

        return new CheckResult(
            'storage_link',
            'public/storage link',
            $ok ? CheckResult::PASS : CheckResult::WARN,
            $ok ? 'Present' : 'Missing',
            $ok ? null : 'Run php artisan storage:link (or copy assets for hosts without symlinks).',
        );
    }

    private function appDebug(): CheckResult
    {
        $debug = (bool) config('app.debug');
        $prod = app()->environment('production');
        if ($prod && $debug) {
            return new CheckResult('app_debug', 'APP_DEBUG', CheckResult::FAIL, 'true in production', 'Set APP_DEBUG=false in production.');
        }

        return new CheckResult('app_debug', 'APP_DEBUG', CheckResult::PASS, $debug ? 'true' : 'false');
    }

    private function appEnv(): CheckResult
    {
        $env = (string) app()->environment();

        return new CheckResult(
            'app_env',
            'APP_ENV',
            in_array($env, ['production', 'local', 'testing', 'staging'], true) ? CheckResult::PASS : CheckResult::WARN,
            $env,
        );
    }

    private function appUrl(): CheckResult
    {
        $configured = rtrim((string) config('app.url'), '/');
        try {
            $request = request();
            $current = rtrim($request->getSchemeAndHttpHost(), '/');
        } catch (\Throwable) {
            return new CheckResult('app_url', 'APP_URL', CheckResult::PASS, $configured ?: '(empty)');
        }

        if ($configured === '' || ! app()->runningInConsole() && $current !== '' && ! str_starts_with($current, $configured) && $configured !== $current) {
            // Only warn when we have a real HTTP host that clearly differs.
            if (! app()->runningInConsole() && $current !== '' && $configured !== '' && $configured !== $current) {
                return new CheckResult(
                    'app_url',
                    'APP_URL vs request',
                    CheckResult::WARN,
                    "{$configured} vs {$current}",
                    'Set APP_URL to the public site URL.',
                );
            }
        }

        return new CheckResult('app_url', 'APP_URL', CheckResult::PASS, $configured ?: '(empty)');
    }

    private function https(): CheckResult
    {
        if (app()->runningInConsole()) {
            return new CheckResult('https', 'HTTPS', CheckResult::PASS, 'n/a (CLI)');
        }
        $secure = request()->isSecure() || str_starts_with((string) config('app.url'), 'https://');

        return new CheckResult(
            'https',
            'HTTPS',
            $secure || app()->environment('local', 'testing') ? CheckResult::PASS : CheckResult::WARN,
            $secure ? 'Secure' : 'Not HTTPS',
            $secure ? null : 'Serve the site over HTTPS in production.',
        );
    }

    private function cacheState(): CheckResult
    {
        $config = app()->configurationIsCached();
        $routes = app()->routesAreCached();
        $views = app()->bound('view') && method_exists(app('view'), '') ? false : false;
        $msg = 'config='.($config ? 'cached' : 'live').', routes='.($routes ? 'cached' : 'live');

        if (app()->environment('production') && (! $config || ! $routes)) {
            return new CheckResult(
                'cache_state',
                'Config/route cache',
                CheckResult::WARN,
                $msg,
                'Run php artisan config:cache && php artisan route:cache in production.',
            );
        }

        return new CheckResult('cache_state', 'Config/route cache', CheckResult::PASS, $msg);
    }

    private function scheduler(): CheckResult
    {
        $active = SchedulerHeartbeat::isActive(10);
        $last = SchedulerHeartbeat::lastRun();

        return new CheckResult(
            'scheduler',
            'Scheduler heartbeat',
            $active ? CheckResult::PASS : CheckResult::WARN,
            $last ? 'Last run '.$last->diffForHumans() : 'Never',
            $active ? null : 'Add a cron: * * * * * php /path/to/artisan schedule:run',
        );
    }

    private function procOpen(): CheckResult
    {
        $env = app(GitEnvironment::class);
        $ok = $env->available();

        return new CheckResult(
            'proc_open',
            'proc_open (Git)',
            $ok ? CheckResult::PASS : CheckResult::WARN,
            $ok ? 'Available' : 'Unavailable — Git disabled',
            $ok ? null : 'Enable proc_open and install git to use Git integration.',
        );
    }

    private function diskSpace(): CheckResult
    {
        $free = @disk_free_space(base_path());
        if ($free === false) {
            return new CheckResult('disk_space', 'Disk space', CheckResult::WARN, 'Unknown');
        }
        $gb = $free / 1024 / 1024 / 1024;
        $status = $gb < 0.1 ? CheckResult::FAIL : ($gb < 0.5 ? CheckResult::WARN : CheckResult::PASS);

        return new CheckResult(
            'disk_space',
            'Disk space',
            $status,
            round($gb, 2).' GB free',
            $status === CheckResult::PASS ? null : 'Free up disk space on the host.',
        );
    }

    private function mail(): CheckResult
    {
        $mailer = (string) config('mail.default');
        $ok = $mailer !== '' && $mailer !== 'array' || app()->environment('testing', 'local');

        return new CheckResult(
            'mail',
            'Mail configuration',
            $ok || app()->environment('testing') ? CheckResult::PASS : CheckResult::WARN,
            'mailer='.$mailer,
            $ok ? null : 'Configure MAIL_* for password resets and form notifications.',
        );
    }

    private function storageDrivers(): CheckResult
    {
        $parts = [];
        foreach (['entries', 'users', 'terms', 'assets', 'collections'] as $repo) {
            $parts[] = $repo.'='.Drivers::for($repo);
        }

        return new CheckResult('storage_drivers', 'Storage drivers', CheckResult::PASS, implode(', ', $parts));
    }

    private function database(): CheckResult
    {
        $usesDb = Drivers::for('entries') === Drivers::DATABASE
            || Drivers::for('users') === Drivers::DATABASE;
        if (! $usesDb) {
            return new CheckResult('database', 'Database connectivity', CheckResult::PASS, 'Not required (file driver)');
        }
        try {
            DB::connection(config('crom.database.connection'))->select('select 1');
            $tables = Schema::connection(config('crom.database.connection'))->hasTable('crom_entries');

            return new CheckResult(
                'database',
                'Database connectivity',
                $tables ? CheckResult::PASS : CheckResult::FAIL,
                $tables ? 'Connected' : 'Connected but crom_entries missing',
                $tables ? null : 'Run php artisan migrate.',
            );
        } catch (\Throwable $e) {
            return new CheckResult(
                'database',
                'Database connectivity',
                CheckResult::FAIL,
                $e->getMessage(),
                'Fix DB credentials and run migrations.',
            );
        }
    }

    private function searchFreshness(): CheckResult
    {
        $search = app(SearchManager::class);
        if (! $search->enabled()) {
            return new CheckResult('search', 'Search index', CheckResult::PASS, 'Search disabled');
        }

        return new CheckResult(
            'search',
            'Search index',
            CheckResult::PASS,
            'Configured',
            'Rebuild from Utilities if results look stale.',
        );
    }

    private function staticCache(): CheckResult
    {
        $static = app(StaticCache::class);
        if (! $static->enabled()) {
            return new CheckResult('static_cache', 'Static cache', CheckResult::PASS, 'Off');
        }
        $strategy = $static->strategy();
        if ($strategy === 'file') {
            $htaccess = public_path('.htaccess');
            $contents = is_file($htaccess) ? (string) file_get_contents($htaccess) : '';
            $hasBlock = str_contains($contents, 'CROM STATIC START');

            return new CheckResult(
                'static_cache',
                'Static cache + .htaccess',
                $hasBlock ? CheckResult::PASS : CheckResult::WARN,
                'strategy=file, htaccess='.($hasBlock ? 'ok' : 'missing'),
                $hasBlock ? null : 'Run php artisan crom:static:install to add the Apache rewrite block.',
            );
        }

        return new CheckResult('static_cache', 'Static cache', CheckResult::PASS, 'strategy='.$strategy);
    }

    private function corsOverlap(): CheckResult
    {
        $prefix = trim((string) config('crom.api.route', 'api/crom'), '/');
        $paths = (array) config('cors.paths', []);
        $overlap = false;
        foreach ($paths as $path) {
            $path = (string) $path;
            if ($path === $prefix || $path === $prefix.'/*' || str_starts_with($prefix, rtrim(str_replace('*', '', $path), '/'))) {
                $overlap = true;
                break;
            }
            // api/* overlaps api/crom
            if ($path === 'api/*' || $path === 'api*') {
                $overlap = true;
                break;
            }
        }

        return new CheckResult(
            'cors_paths',
            'Laravel cors.paths vs Crom API',
            $overlap ? CheckResult::WARN : CheckResult::PASS,
            $overlap ? 'Overlap detected with '.$prefix : 'No overlap',
            $overlap ? 'Remove Crom API prefix from cors.paths; HandleApiCors already owns it.' : null,
        );
    }

    private function maintenance(): CheckResult
    {
        $on = app()->isDownForMaintenance();

        return new CheckResult(
            'maintenance',
            'Maintenance mode',
            $on ? CheckResult::WARN : CheckResult::PASS,
            $on ? 'On' : 'Off',
            $on ? 'Run php artisan up when ready.' : null,
        );
    }

    private function phpLimits(): CheckResult
    {
        $memory = ini_get('memory_limit');
        $maxExec = (int) ini_get('max_execution_time');
        $upload = ini_get('upload_max_filesize');
        $post = ini_get('post_max_size');
        $memoryBytes = $this->toBytes((string) $memory);
        $issues = [];
        if ($memoryBytes > 0 && $memoryBytes < 128 * 1024 * 1024) {
            $issues[] = 'memory_limit < 128M';
        }
        if ($maxExec > 0 && $maxExec < 30) {
            $issues[] = 'max_execution_time < 30';
        }
        if ($this->toBytes((string) $upload) > 0 && $this->toBytes((string) $upload) < 8 * 1024 * 1024) {
            $issues[] = 'upload_max_filesize < 8M';
        }
        if ($this->toBytes((string) $post) > 0 && $this->toBytes((string) $post) < 8 * 1024 * 1024) {
            $issues[] = 'post_max_size < 8M';
        }

        $msg = "memory={$memory}, max_execution_time={$maxExec}, upload={$upload}, post={$post}";

        return new CheckResult(
            'php_limits',
            'PHP limits',
            $issues === [] ? CheckResult::PASS : CheckResult::WARN,
            $msg.($issues ? ' — '.implode('; ', $issues) : ''),
            $issues === [] ? null : 'Raise PHP limits for imports/backups (memory_limit, max_execution_time, upload/post sizes).',
        );
    }

    private function documentRoot(): CheckResult
    {
        $rootHtaccess = base_path('.htaccess');
        $publicExists = is_dir(public_path());
        $hasRootHtaccess = is_file($rootHtaccess);
        $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $pointsPublic = $docRoot !== '' && (
            realpath($docRoot) === realpath(public_path())
            || str_ends_with(rtrim(str_replace('\\', '/', $docRoot), '/'), '/public')
        );

        if (app()->runningInConsole() && ! isset($_SERVER['DOCUMENT_ROOT'])) {
            return new CheckResult(
                'document_root',
                'Document root',
                ($publicExists && ($hasRootHtaccess || true)) ? CheckResult::PASS : CheckResult::WARN,
                $hasRootHtaccess ? 'Root .htaccess present' : 'Check docroot points to /public',
                'Point the vhost document root at /public, or keep the root .htaccess that rewrites into public/.',
            );
        }

        if ($pointsPublic || $hasRootHtaccess) {
            return new CheckResult('document_root', 'Document root', CheckResult::PASS, $pointsPublic ? 'Points to /public' : 'Root .htaccess present');
        }

        return new CheckResult(
            'document_root',
            'Document root',
            CheckResult::WARN,
            'May not be /public',
            'Point the document root at /public or ensure the root .htaccess is present.',
        );
    }

    private function envNotPublic(): CheckResult
    {
        $publicEnv = public_path('.env');
        $reachable = is_file($publicEnv);

        return new CheckResult(
            'env_public',
            '.env not publicly reachable',
            $reachable ? CheckResult::FAIL : CheckResult::PASS,
            $reachable ? 'public/.env exists' : 'OK',
            $reachable ? 'Remove public/.env immediately.' : null,
        );
    }

    private function zipExtension(): CheckResult
    {
        $ok = SafeZip::available();

        return new CheckResult(
            'zip',
            'Zip extension',
            $ok ? CheckResult::PASS : CheckResult::WARN,
            $ok ? 'Available' : SafeZip::missingMessage(),
            $ok ? null : SafeZip::missingMessage(),
        );
    }

    private function toBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $num = (float) $value;

        return (int) match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $num,
        };
    }
}
