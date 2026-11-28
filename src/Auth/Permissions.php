<?php

declare(strict_types=1);

namespace Crom\Auth;

use Crom\Contracts\CollectionRepository;
use Crom\Resources\ResourceManager;

/**
 * Catalog of CP permission strings. A broader permission grants its children:
 * `collections` covers `collections.blog.edit`; `collections.blog` covers
 * `collections.blog.edit`; an exact match also grants.
 */
final class Permissions
{
    public const ACTIONS = ['view', 'create', 'edit', 'publish', 'delete'];

    public const RESOURCE_ACTIONS = ['view', 'create', 'edit', 'delete'];

    /**
     * Flat list of assignable permission keys (excluding per-collection expansions).
     *
     * @return array<int, string>
     */
    public static function base(): array
    {
        return [
            'cp',
            'collections',
            'resources',
            'globals',
            'assets',
            'taxonomies',
            'navigation',
            'forms',
            'blueprints',
            'fieldsets',
            'users',
            'groups',
            'utilities',
            'import',
            'backups',
            'health.view',
            'seo',
            'seo.health.view',
            'git.view',
            'addons.view',
            'addons.edit',
            'sites',
            'settings',
            'settings.sites.edit',
            'settings.email.edit',
            'settings.maintenance.edit',
            'settings.cp.edit',
            'settings.advanced.edit',
        ];
    }

    /**
     * Permissions shown in the CP, grouped for the Groups / Permissions screens.
     *
     * @return array<string, array<int, array{key: string, label: string}>>
     */
    public static function catalog(?CollectionRepository $collections = null): array
    {
        $collections ??= app(CollectionRepository::class);

        $siteItems = [
            ['key' => 'sites', 'label' => __('All sites')],
        ];

        foreach (app(\Crom\Sites\Sites::class)->all() as $site) {
            $siteItems[] = [
                'key' => 'sites.'.$site->handle().'.access',
                'label' => __('Site: :name', ['name' => $site->name()]),
            ];
        }

        $catalog = [
            __('Access') => [
                ['key' => 'cp', 'label' => __('Access the control panel')],
                ...$siteItems,
            ],
            __('Collections (all)') => [
                ['key' => 'collections', 'label' => __('All collections — full access')],
                ...array_map(fn (string $action) => [
                    'key' => 'collections.'.$action,
                    'label' => __('All collections — :action', ['action' => $action]),
                ], self::ACTIONS),
            ],
        ];

        foreach ($collections->all() as $collection) {
            $handle = $collection->handle();
            $catalog[__('Collection: :title', ['title' => $collection->title()])] = [
                ['key' => 'collections.'.$handle, 'label' => __('Full access')],
                ...array_map(fn (string $action) => [
                    'key' => 'collections.'.$handle.'.'.$action,
                    'label' => ucfirst($action),
                ], self::ACTIONS),
            ];
        }

        $resourceItems = [
            ['key' => 'resources', 'label' => __('All resources — full access')],
            ...array_map(fn (string $action) => [
                'key' => 'resources.'.$action,
                'label' => __('All resources — :action', ['action' => $action]),
            ], self::RESOURCE_ACTIONS),
        ];
        $catalog[__('Resources (all)')] = $resourceItems;

        foreach (app(ResourceManager::class)->all() as $resource) {
            $handle = $resource->handle();
            $catalog[__('Resource: :title', ['title' => $resource->title()])] = [
                ['key' => 'resources.'.$handle, 'label' => __('Full access')],
                ...array_map(fn (string $action) => [
                    'key' => 'resources.'.$handle.'.'.$action,
                    'label' => ucfirst($action),
                ], self::RESOURCE_ACTIONS),
            ];
        }

        $catalog[__('Content')] = [
            ['key' => 'globals', 'label' => __('Globals')],
            ['key' => 'assets', 'label' => __('Assets')],
            ['key' => 'taxonomies', 'label' => __('Taxonomies & terms')],
            ['key' => 'navigation', 'label' => __('Navigation')],
            ['key' => 'forms', 'label' => __('Forms & submissions')],
        ];

        $catalog[__('Fields')] = [
            ['key' => 'blueprints', 'label' => __('Blueprints')],
            ['key' => 'fieldsets', 'label' => __('Fieldsets')],
        ];

        $catalog[__('Users')] = [
            ['key' => 'users', 'label' => __('Users')],
            ['key' => 'groups', 'label' => __('Groups')],
        ];

        $catalog[__('Tools')] = [
            ['key' => 'utilities', 'label' => __('Utilities')],
            ['key' => 'import', 'label' => __('Import & export')],
            ['key' => 'backups', 'label' => __('Backups')],
            ['key' => 'health.view', 'label' => __('Health / doctor')],
            ['key' => 'seo', 'label' => __('Redirects & 404s')],
            ['key' => 'seo.health.view', 'label' => __('SEO health dashboard')],
            ['key' => 'git.view', 'label' => __('Git')],
            ['key' => 'addons.view', 'label' => __('View add-ons')],
            ['key' => 'addons.edit', 'label' => __('Manage add-ons')],
        ];

        foreach (app(\Crom\Addon\AddonManager::class)->permissions() as $perm) {
            if (is_string($perm)) {
                $catalog[__('Tools')][] = ['key' => $perm, 'label' => $perm];
            } elseif (is_array($perm) && isset($perm['key'])) {
                $group = $perm['group'] ?? __('Add-ons');
                $catalog[$group] ??= [];
                $catalog[$group][] = ['key' => $perm['key'], 'label' => $perm['label'] ?? $perm['key']];
            }
        }

        $catalog[__('Settings')] = [
            ['key' => 'settings', 'label' => __('All settings')],
            ['key' => 'settings.sites.edit', 'label' => __('Sites')],
            ['key' => 'settings.email.edit', 'label' => __('Email')],
            ['key' => 'settings.maintenance.edit', 'label' => __('Maintenance')],
            ['key' => 'settings.cp.edit', 'label' => __('Control panel appearance')],
            ['key' => 'settings.advanced.edit', 'label' => __('Advanced (super admins)')],
        ];

        return $catalog;
    }

    /**
     * Whether $granted covers $needed (exact match or a parent prefix).
     *
     * @param  array<int, string>  $granted
     */
    public static function allows(array $granted, string $needed): bool
    {
        $needed = strtolower(trim($needed));

        if ($needed === '') {
            return false;
        }

        foreach ($granted as $permission) {
            $permission = strtolower(trim((string) $permission));

            if ($permission === '' || $permission === '*') {
                continue;
            }

            if ($permission === $needed || str_starts_with($needed, $permission.'.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    public static function knownKeys(?CollectionRepository $collections = null): array
    {
        $keys = [];

        foreach (self::catalog($collections) as $items) {
            foreach ($items as $item) {
                $keys[] = $item['key'];
            }
        }

        return array_values(array_unique($keys));
    }
}
