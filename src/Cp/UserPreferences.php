<?php

declare(strict_types=1);

namespace Crom\Cp;

use Crom\Support\Files;
use Crom\Support\Yaml;

/**
 * Per-user CP preferences (theme, dashboard widgets, entry-list columns & filters).
 * Stored as YAML under storage so they work on shared hosting without a DB.
 */
final class UserPreferences
{
    public const THEMES = ['light', 'dark', 'system'];

    public const WIDGETS = ['recent', 'drafts', 'counts', 'create'];

    public const ENTRY_COLUMNS = ['title', 'status', 'slug', 'date', 'updated_at', 'url'];

    public function __construct(
        private readonly string $directory,
    ) {}

    /**
     * @return array{theme: string, widgets: list<string>, columns: array<string, list<string>>, filters: array<string, list<array{name: string, search: string, status: string, sort: string, direction: string}>>}
     */
    public function get(string $userId): array
    {
        $defaults = [
            'theme' => 'system',
            'widgets' => self::WIDGETS,
            'columns' => [],
            'filters' => [],
            'site' => null,
        ];

        $path = $this->path($userId);

        if (! is_file($path)) {
            return $defaults;
        }

        $data = Yaml::parseFile($path);

        return [
            'theme' => in_array($data['theme'] ?? null, self::THEMES, true) ? $data['theme'] : 'system',
            'widgets' => $this->normalizeWidgets($data['widgets'] ?? self::WIDGETS),
            'columns' => is_array($data['columns'] ?? null) ? $data['columns'] : [],
            'filters' => is_array($data['filters'] ?? null) ? $data['filters'] : [],
            'site' => is_string($data['site'] ?? null) ? $data['site'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array{theme: string, widgets: list<string>, columns: array<string, list<string>>, filters: array<string, list<array{name: string, search: string, status: string, sort: string, direction: string}>>}
     */
    public function put(string $userId, array $patch): array
    {
        $current = $this->get($userId);

        if (isset($patch['theme']) && in_array($patch['theme'], self::THEMES, true)) {
            $current['theme'] = $patch['theme'];
        }

        if (array_key_exists('site', $patch)) {
            $current['site'] = is_string($patch['site']) && $patch['site'] !== '' ? $patch['site'] : null;
        }

        if (array_key_exists('widgets', $patch)) {
            $current['widgets'] = $this->normalizeWidgets($patch['widgets']);
        }

        if (isset($patch['columns']) && is_array($patch['columns'])) {
            foreach ($patch['columns'] as $collection => $columns) {
                if (! is_string($collection) || ! is_array($columns)) {
                    continue;
                }
                $current['columns'][$collection] = $this->normalizeColumns($columns);
            }
        }

        if (isset($patch['filters']) && is_array($patch['filters'])) {
            foreach ($patch['filters'] as $collection => $filters) {
                if (! is_string($collection) || ! is_array($filters)) {
                    continue;
                }
                $current['filters'][$collection] = $this->normalizeFilters($filters);
            }
        }

        Files::atomicWrite($this->path($userId), Yaml::dump($current));

        return $current;
    }

    /**
     * @return list<string>
     */
    public function columnsFor(string $userId, string $collection, array $defaults): array
    {
        $saved = $this->get($userId)['columns'][$collection] ?? null;

        return is_array($saved) && $saved !== [] ? $this->normalizeColumns($saved) : $this->normalizeColumns($defaults);
    }

    /**
     * @return list<array{name: string, search: string, status: string, sort: string, direction: string, filters: array<string, string>}>
     */
    public function filtersFor(string $userId, string $collection): array
    {
        $saved = $this->get($userId)['filters'][$collection] ?? [];

        return $this->normalizeFilters(is_array($saved) ? $saved : []);
    }

    /**
     * Preference key for a custom resource's saved listing filters.
     */
    public static function resourceFilterKey(string $handle): string
    {
        return 'resource:'.$handle;
    }

    private function path(string $userId): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $userId) ?: 'user';

        return rtrim($this->directory, '/').'/'.$safe.'.yaml';
    }

    /**
     * @param  mixed  $widgets
     * @return list<string>
     */
    private function normalizeWidgets(mixed $widgets): array
    {
        if (! is_array($widgets)) {
            return self::WIDGETS;
        }

        $allowed = array_merge(self::WIDGETS, array_keys(app(\Crom\Addon\AddonManager::class)->widgets()));
        $picked = array_values(array_intersect($allowed, array_filter($widgets, 'is_string')));

        return $picked !== [] ? $picked : self::WIDGETS;
    }

    /**
     * @param  array<int, mixed>  $columns
     * @return list<string>
     */
    private function normalizeColumns(array $columns): array
    {
        $picked = array_values(array_intersect(self::ENTRY_COLUMNS, array_filter($columns, 'is_string')));

        return in_array('title', $picked, true) ? $picked : array_values(array_unique(['title', ...$picked]));
    }

    /**
     * @param  array<int, mixed>  $filters
     * @return list<array{name: string, search: string, status: string, sort: string, direction: string, filters: array<string, string>}>
     */
    private function normalizeFilters(array $filters): array
    {
        $out = [];

        foreach ($filters as $filter) {
            if (! is_array($filter) || ! is_string($filter['name'] ?? null) || trim($filter['name']) === '') {
                continue;
            }

            $fieldFilters = [];
            if (is_array($filter['filters'] ?? null)) {
                foreach ($filter['filters'] as $handle => $value) {
                    if (! is_string($handle) || $handle === '') {
                        continue;
                    }
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $fieldFilters[$handle] = is_scalar($value) ? (string) $value : '';
                }
            }

            $out[] = [
                'name' => trim($filter['name']),
                'search' => is_string($filter['search'] ?? null) ? $filter['search'] : '',
                'status' => in_array($filter['status'] ?? '', ['published', 'draft', ''], true) ? (string) ($filter['status'] ?? '') : '',
                'sort' => is_string($filter['sort'] ?? null) ? $filter['sort'] : '',
                'direction' => ($filter['direction'] ?? '') === 'desc' ? 'desc' : 'asc',
                'filters' => $fieldFilters,
            ];
        }

        return array_slice($out, 0, 20);
    }
}
