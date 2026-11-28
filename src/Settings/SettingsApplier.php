<?php

declare(strict_types=1);

namespace Crom\Settings;

use Crom\Contracts\GlobalRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * Applies CP-managed settings at runtime (works with config:cache).
 */
class SettingsApplier
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ConfigRepository $config,
        private readonly GlobalRepository $globals,
    ) {}

    public function apply(): void
    {
        $this->applyMail();
        $this->applyAdvanced();
        $this->applyGeneralRuntime();
    }

    private function applyMail(): void
    {
        $email = $this->settings->bag('email');

        if (! empty($email['from_address'])) {
            $this->config->set('mail.from.address', $email['from_address']);
        }
        if (! empty($email['from_name'])) {
            $this->config->set('mail.from.name', $email['from_name']);
        }
    }

    private function applyAdvanced(): void
    {
        $advanced = $this->settings->bag('advanced');

        if (! ConfigLock::locked('static_caching') && array_key_exists('static_caching', $advanced)) {
            $strategy = $advanced['static_caching'];
            $this->config->set('crom.static_caching.strategy', $strategy === '' ? null : $strategy);
        }

        if (! ConfigLock::locked('api') && array_key_exists('api', $advanced)) {
            $this->config->set('crom.api.enabled', (bool) $advanced['api']);
        }

        if (! ConfigLock::locked('graphql') && array_key_exists('graphql', $advanced)) {
            $this->config->set('crom.graphql.enabled', (bool) $advanced['graphql']);
        }

        if (! ConfigLock::locked('revisions') && array_key_exists('revisions', $advanced)) {
            $this->config->set('crom.revisions.enabled', (bool) $advanced['revisions']);
        }

        if (! ConfigLock::locked('search_auto_update') && array_key_exists('search_auto_update', $advanced)) {
            $this->config->set('crom.search.auto_update', (bool) $advanced['search_auto_update']);
        } elseif ($this->config->get('crom.search.auto_update') === null) {
            $this->config->set('crom.search.auto_update', true);
        }

        if (! ConfigLock::locked('git') && array_key_exists('git', $advanced)) {
            $this->config->set('crom.git.enabled', (bool) $advanced['git']);
        }
        if (! ConfigLock::locked('git_auto_commit') && array_key_exists('git_auto_commit', $advanced)) {
            $this->config->set('crom.git.auto_commit', (bool) $advanced['git_auto_commit']);
        }
        if (! ConfigLock::locked('git_auto_push') && array_key_exists('git_auto_push', $advanced)) {
            $this->config->set('crom.git.auto_push', (bool) $advanced['git_auto_push']);
        }
        if (! ConfigLock::locked('git_remote') && array_key_exists('git_remote', $advanced) && is_string($advanced['git_remote']) && $advanced['git_remote'] !== '') {
            $this->config->set('crom.git.remote', $advanced['git_remote']);
        }
        if (! ConfigLock::locked('git_branch') && array_key_exists('git_branch', $advanced)) {
            $branch = $advanced['git_branch'];
            $this->config->set('crom.git.branch', is_string($branch) && $branch !== '' ? $branch : null);
        }
        if (! ConfigLock::locked('git_content_branch') && array_key_exists('git_content_branch', $advanced)) {
            $content = $advanced['git_content_branch'];
            $this->config->set('crom.git.content_branch', is_string($content) && $content !== '' ? $content : null);
        }
        if (array_key_exists('git_message', $advanced) && is_string($advanced['git_message']) && $advanced['git_message'] !== '') {
            $this->config->set('crom.git.message', $advanced['git_message']);
        }
        if (array_key_exists('git_use_cp_user', $advanced)) {
            $this->config->set('crom.git.user.use_cp_user', (bool) $advanced['git_use_cp_user']);
        }

        if (! ConfigLock::locked('backups') && array_key_exists('backups', $advanced)) {
            $this->config->set('crom.backups.enabled', (bool) $advanced['backups']);
        }
        if (! ConfigLock::locked('backups_schedule') && array_key_exists('backups_schedule', $advanced) && is_string($advanced['backups_schedule'])) {
            $this->config->set('crom.backups.schedule', $advanced['backups_schedule']);
        }
        if (! ConfigLock::locked('backups_retention') && array_key_exists('backups_retention', $advanced)) {
            $this->config->set('crom.backups.retention', (int) $advanced['backups_retention']);
        }
        if (! ConfigLock::locked('backups_include_assets') && array_key_exists('backups_include_assets', $advanced)) {
            $this->config->set('crom.backups.include_assets', (bool) $advanced['backups_include_assets']);
        }
    }

    private function applyGeneralRuntime(): void
    {
        try {
            $general = $this->settings->general();
        } catch (\Throwable) {
            return;
        }

        $name = $this->settings->siteName();
        if ($name !== '') {
            $this->config->set('crom.site.name', $name);
        }

        if (! empty($general['timezone']) && is_string($general['timezone'])) {
            // Do not call date_default_timezone_set here — Laravel owns app.timezone.
            // Templates can read settings:timezone; we only mirror into crom.site.
            $this->config->set('crom.site.timezone', $general['timezone']);
        }

        if (! empty($general['default_locale']) && is_string($general['default_locale'])) {
            $this->config->set('crom.site.locale', $general['default_locale']);
        }
    }
}
