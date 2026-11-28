<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Api\ResponseCache;
use GraphQL\Error\DebugFlag;
use GraphQL\GraphQL;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\QueryDepth;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class GraphQlController
{
    public function __construct(
        private readonly SchemaCache $schemas,
        private readonly ResponseCache $responseCache,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $query = $input['query'] ?? null;

        if (! is_string($query) || trim($query) === '') {
            return response()->json(['errors' => [['message' => 'GraphQL query is required.']]], 400);
        }

        $variables = $input['variables'] ?? null;
        if (is_string($variables)) {
            $decoded = json_decode($variables, true);
            $variables = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($variables)) {
            $variables = null;
        }

        $operationName = $input['operationName'] ?? null;
        $operationName = is_string($operationName) ? $operationName : null;

        $isMutation = preg_match('/^\s*(mutation)\b/i', ltrim($query)) === 1
            || (is_string($operationName) && str_starts_with(strtolower($operationName), 'mut'));

        // Prefer explicit operation detection via parse when possible; heuristic is fine for cache skip.
        if (preg_match('/\bmutation\b/i', $query) && ! preg_match('/\bquery\b/i', $query)) {
            $isMutation = true;
        }

        $run = function () use ($query, $variables, $operationName, $request): JsonResponse {
            $this->configureSecurityRules();
            $schema = $this->schemas->get();
            $debug = config('app.debug') ? DebugFlag::INCLUDE_DEBUG_MESSAGE : DebugFlag::NONE;

            $result = GraphQL::executeQuery(
                $schema,
                $query,
                null,
                $request,
                $variables,
                $operationName,
            )->toArray($debug);

            return response()->json($result);
        };

        $ttl = $this->responseCache->ttl();
        if ($isMutation || $ttl <= 0) {
            return $run();
        }

        $key = 'crom.graphql.response.v'.$this->responseCache->version().'.'.sha1(json_encode([
            $query,
            $variables,
            $operationName,
            $request->header('Authorization'),
        ]) ?: '');

        $cached = $this->store()->get($key);
        if (is_array($cached) && isset($cached['body'])) {
            return response()->json($cached['body'], $cached['status'] ?? 200)
                ->header('X-Crom-Cache', 'HIT');
        }

        $response = $run();
        $decoded = json_decode($response->getContent() ?: 'null', true);
        $this->store()->put($key, [
            'body' => $decoded,
            'status' => $response->getStatusCode(),
        ], $ttl);
        $response->headers->set('X-Crom-Cache', 'MISS');

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        if ($request->isJson()) {
            $json = $request->json()->all();
            if ($json !== []) {
                return $json;
            }
        }

        if ($request->filled('query')) {
            return $request->all();
        }

        $raw = $request->getContent();
        if (is_string($raw) && $raw !== '' && str_contains((string) $request->header('Content-Type'), 'application/graphql')) {
            return ['query' => $raw];
        }

        $decoded = json_decode(is_string($raw) ? $raw : '', true);

        return is_array($decoded) ? $decoded : [];
    }

    private function configureSecurityRules(): void
    {
        $maxDepth = (int) config('crom.graphql.max_depth', 15);
        $maxComplexity = (int) config('crom.graphql.max_complexity', 250);

        DocumentValidator::addRule(new QueryDepth(max(0, $maxDepth)));
        DocumentValidator::addRule(new QueryComplexity(max(0, $maxComplexity)));

        if (! $this->schemas->introspectionEnabled()) {
            DocumentValidator::addRule(new DisableIntrospection(DisableIntrospection::ENABLED));
        } else {
            // Ensure introspection is allowed (override a previously enabled rule in long-lived workers).
            DocumentValidator::addRule(new DisableIntrospection(DisableIntrospection::DISABLED));
        }
    }

    private function store(): CacheRepository
    {
        $name = config('crom.index.cache_store');

        return $name ? Cache::store($name) : Cache::store();
    }
}
