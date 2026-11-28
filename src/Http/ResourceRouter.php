<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Illuminate\Http\Request;

/**
 * Matches a request path against configured resource routes.
 */
final class ResourceRouter
{
    public function __construct(private readonly ResourceManager $resources) {}

    /**
     * @return array{0: Resource, 1: array<string, string>}|null
     */
    public function match(Request $request): ?array
    {
        $path = '/'.ltrim($request->getPathInfo(), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }

        foreach ($this->resources->all() as $resource) {
            $pattern = $resource->route();
            if ($pattern === null) {
                continue;
            }

            $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) {
                return '(?P<'.$m[1].'>[^/]+)';
            }, $pattern) ?? $pattern;

            $regex = '#^'.rtrim(str_replace('#', '\#', $regex), '/').'/?$#';

            if (! preg_match($regex, $path, $matches)) {
                continue;
            }

            $bindings = [];
            foreach ($matches as $key => $value) {
                if (is_string($key) && $key !== '') {
                    $bindings[$key] = urldecode((string) $value);
                }
            }

            return [$resource, $bindings];
        }

        return null;
    }
}
