<?php

declare(strict_types=1);

namespace Crom\Api;

/**
 * Minimal OpenAPI 3 document for the Crom REST API.
 */
final class OpenApiGenerator
{
    /**
     * @return array<string, mixed>
     */
    public function generate(): array
    {
        $prefix = '/'.trim((string) config('crom.api.route', 'api/crom'), '/');

        $paths = [
            $prefix.'/collections' => $this->get('List collections'),
            $prefix.'/collections/{collection}/entries' => array_merge(
                $this->get('List entries', true),
                $this->post('Create entry'),
            ),
            $prefix.'/collections/{collection}/entries/{id}' => array_merge(
                $this->get('Get entry'),
                [
                    'patch' => $this->op('Update entry'),
                    'delete' => $this->op('Delete entry'),
                ],
            ),
            $prefix.'/collections/{collection}/tree' => $this->get('Collection tree'),
            $prefix.'/taxonomies/{taxonomy}/terms' => array_merge(
                $this->get('List terms', true),
                $this->post('Create term'),
            ),
            $prefix.'/taxonomies/{taxonomy}/terms/{slug}' => array_merge(
                $this->get('Get term'),
                [
                    'patch' => $this->op('Update term'),
                    'delete' => $this->op('Delete term'),
                ],
            ),
            $prefix.'/globals' => $this->get('List globals'),
            $prefix.'/globals/{handle}' => $this->get('Get global'),
            $prefix.'/navigation/{handle}/tree' => $this->get('Navigation tree'),
            $prefix.'/assets' => $this->get('List assets'),
            $prefix.'/assets/{id}' => $this->get('Get asset'),
            $prefix.'/sites' => $this->get('List sites'),
            $prefix.'/search/{index}' => $this->get('Search', true),
            $prefix.'/forms/{handle}' => $this->get('Form definition'),
            $prefix.'/forms/{handle}/submissions' => $this->post('Submit form'),
            $prefix.'/resources/{resource}' => array_merge(
                $this->get('List resource records', true),
                $this->post('Create resource record'),
            ),
            $prefix.'/resources/{resource}/{id}' => array_merge(
                $this->get('Get resource record'),
                [
                    'patch' => $this->op('Update resource record'),
                    'delete' => $this->op('Delete resource record'),
                ],
            ),
            $prefix.'/openapi.json' => $this->get('This OpenAPI document'),
        ];

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Crom REST API',
                'version' => \Crom\Crom::VERSION,
                'description' => 'Read/write content API. Disabled by default (crom.api.enabled).',
            ],
            'servers' => [['url' => url('/')]],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'API token',
                    ],
                ],
            ],
            'security' => [['bearerAuth' => []]],
            'paths' => $paths,
        ];
    }

    /** @return array<string, mixed> */
    private function get(string $summary, bool $list = false): array
    {
        return ['get' => $this->op($summary, $list)];
    }

    /** @return array<string, mixed> */
    private function post(string $summary): array
    {
        return ['post' => $this->op($summary)];
    }

    /** @return array<string, mixed> */
    private function op(string $summary, bool $list = false): array
    {
        $params = [
            ['name' => 'site', 'in' => 'query', 'schema' => ['type' => 'string']],
            ['name' => 'fields', 'in' => 'query', 'schema' => ['type' => 'string']],
            ['name' => 'include', 'in' => 'query', 'schema' => ['type' => 'string']],
        ];

        if ($list) {
            $params[] = ['name' => 'filter', 'in' => 'query', 'schema' => ['type' => 'object'], 'style' => 'deepObject'];
            $params[] = ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string']];
            $params[] = ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']];
            $params[] = ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']];
            $params[] = ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']];
        }

        return [
            'summary' => $summary,
            'parameters' => $params,
            'responses' => [
                '200' => ['description' => 'OK'],
                '401' => ['description' => 'Unauthorized'],
                '403' => ['description' => 'Forbidden'],
                '404' => ['description' => 'Not found'],
            ],
        ];
    }
}
