<?php

declare(strict_types=1);

namespace Crom\Settings;

use Crom\Contracts\GlobalRepository;
use Crom\Contracts\SettingsRepository;
use Crom\Events\SettingsSaved;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Str;

/**
 * High-level settings API: bags, General (settings global), defaults, lazy migrate.
 */
class Settings
{
    public const TABS = ['sites', 'email', 'maintenance', 'cp', 'advanced'];

    public const PUBLIC_BAGS = ['email', 'maintenance', 'cp', 'advanced', 'sites'];

    public function __construct(
        private readonly SettingsRepository $repository,
        private readonly GlobalRepository $globals,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function bag(string $handle): array
    {
        $this->ensureMigrated($handle);

        return array_replace($this->defaults($handle), $this->repository->get($handle));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBag(string $handle, array $data): void
    {
        $merged = array_replace($this->defaults($handle), $data);
        $previous = $this->repository->get($handle);
        $this->snapshot($handle, $previous);
        $this->repository->put($handle, $merged);
    }

    /**
     * General settings live on the settings global.
     *
     * @return array<string, mixed>
     */
    public function general(): array
    {
        $this->ensureGeneralMigrated();
        $global = $this->globals->find('settings');

        return array_replace($this->defaults('general'), $global?->data() ?? []);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveGeneral(array $data): void
    {
        $this->ensureGeneralMigrated();
        $global = $this->globals->find('settings') ?? \Crom\Content\GlobalSet::make('settings')->setTitle('Settings');
        $previous = $global->data();
        $this->snapshot('general', $previous);
        $global->setData(array_replace($this->defaults('general'), $data))->save();
        $this->events->dispatch(new SettingsSaved('general', $global->data()));
    }

    /**
     * Resolved site name: settings → seo → config.
     */
    public function siteName(): string
    {
        $fromSettings = $this->string($this->general()['site_name'] ?? null);
        if ($fromSettings !== null) {
            return $fromSettings;
        }

        $seo = $this->globals->find('seo');
        $fromSeo = $this->string($seo?->get('site_name'));

        return $fromSeo ?? (string) config('crom.site.name', 'Crom Site');
    }

    public function faviconPath(): ?string
    {
        return $this->assetPath($this->general()['favicon'] ?? null)
            ?? $this->assetPath($this->globals->find('seo')?->get('favicon'));
    }

    public function logoPath(?string $variant = 'light'): ?string
    {
        $key = $variant === 'dark' ? 'logo_dark' : 'logo';

        return $this->assetPath($this->general()[$key] ?? null)
            ?? $this->assetPath($this->general()['logo'] ?? null);
    }

    public function maintenanceActive(): bool
    {
        return (bool) ($this->bag('maintenance')['enabled'] ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(string $handle): array
    {
        return match ($handle) {
            'general' => [
                'site_name' => (string) config('crom.site.name', 'Crom Site'),
                'tagline' => '',
                'footer_text' => '',
                'logo' => null,
                'logo_dark' => null,
                'favicon' => null,
                'contact_email' => null,
                'phone' => null,
                'address' => null,
                'social' => [],
                'timezone' => (string) config('app.timezone', 'UTC'),
                'date_format' => 'Y-m-d',
                'default_locale' => (string) config('crom.site.locale', 'en'),
            ],
            'email' => [
                'from_name' => (string) config('mail.from.name', ''),
                'from_address' => (string) config('mail.from.address', ''),
            ],
            'maintenance' => [
                'enabled' => false,
                'message' => 'We will be right back.',
                'template' => null,
                'allowed_ips' => [],
                'retry_after' => 3600,
            ],
            'cp' => [
                'name' => 'Crom',
                'logo' => null,
                'accent' => '#4f46e5',
                'login_background' => null,
                'hide_branding' => false,
            ],
            'advanced' => [
                'static_caching' => null,
                'api' => false,
                'graphql' => false,
                'revisions' => true,
                'search_auto_update' => true,
                'git' => false,
                'git_auto_commit' => true,
                'git_auto_push' => false,
                'git_remote' => 'origin',
                'git_branch' => null,
                'git_content_branch' => null,
                'git_message' => '{action} {type} "{title}" by {user}',
                'git_use_cp_user' => true,
                'backups' => true,
                'backups_schedule' => 'daily',
                'backups_retention' => 7,
                'backups_include_assets' => true,
            ],
            'sites' => [],
            default => [],
        };
    }

    private function ensureMigrated(string $handle): void
    {
        if (in_array($handle, ['email', 'maintenance', 'cp', 'advanced'], true) && $this->repository->get($handle) === []) {
            // Already covered by defaults merge; nothing to write until first save.
        }
    }

    private function ensureGeneralMigrated(): void
    {
        $global = $this->globals->find('settings');
        if ($global === null) {
            return;
        }

        $data = $global->data();
        if (($data['site_name'] ?? null) || ($data['contact_email'] ?? null)) {
            return;
        }

        $seo = $this->globals->find('seo');
        $patched = false;

        if (empty($data['site_name']) && $seo?->get('site_name')) {
            $data['site_name'] = $seo->get('site_name');
            $patched = true;
        }
        if (empty($data['favicon']) && $seo?->get('favicon')) {
            $data['favicon'] = $seo->get('favicon');
            $patched = true;
        }
        if (empty($data['site_name'])) {
            $data['site_name'] = (string) config('crom.site.name', 'Crom Site');
            $patched = true;
        }

        if ($patched) {
            $global->setData($data)->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function snapshot(string $handle, array $data): void
    {
        if (! filter_var(config('crom.revisions.enabled', true), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $dir = rtrim((string) (config('crom.paths.revisions') ?: storage_path('crom/revisions')), '/').'/settings/'.Files::safeHandle($handle);
        Files::atomicWrite($dir.'/'.Str::ulid().'.yaml', Yaml::dump([
            'handle' => $handle,
            'saved_at' => now()->toIso8601String(),
            'data' => $data,
        ]));
    }

    private function string(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? $value : (string) $value;
    }

    private function assetPath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
