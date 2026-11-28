<?php

declare(strict_types=1);

namespace Crom\Api;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived GET response cache + ETag / Cache-Control headers.
 * One global version key is bumped on any content event that can change API output.
 */
final class ResponseCache
{
    public const VERSION_KEY = 'crom.api.cache.version';

    public function ttl(): int
    {
        return max(0, (int) config('crom.api.cache', 60));
    }

    public function version(): int
    {
        return (int) $this->store()->get(self::VERSION_KEY, 1);
    }

    public function bump(): void
    {
        $store = $this->store();
        $current = (int) $store->get(self::VERSION_KEY, 1);
        $store->forever(self::VERSION_KEY, $current + 1);
    }

    /**
     * Listener for entry/term/global/asset/menu (and similar) content events.
     */
    public function handleContentChanged(object $event): void
    {
        $this->bump();
    }

    /**
     * Serve a cached GET JSON response or store a fresh one.
     *
     * @param  callable(): JsonResponse  $callback
     */
    public function remember(Request $request, callable $callback): JsonResponse
    {
        $ttl = $this->ttl();
        $response = null;

        if ($ttl > 0 && $request->isMethod('GET')) {
            $key = $this->key($request);
            $cached = $this->store()->get($key);

            if (is_array($cached) && isset($cached['body'], $cached['etag'])) {
                $response = response()->json($cached['body'], $cached['status'] ?? 200);
                $response->headers->set('ETag', $cached['etag']);
                $response->headers->set('X-Crom-Cache', 'HIT');
            } else {
                $response = $callback();
                $etag = '"'.sha1($response->getContent() ?: '').'"';
                $decoded = json_decode($response->getContent() ?: 'null', true);
                $this->store()->put($key, [
                    'body' => $decoded,
                    'status' => $response->getStatusCode(),
                    'etag' => $etag,
                ], $ttl);
                $response->headers->set('ETag', $etag);
                $response->headers->set('X-Crom-Cache', 'MISS');
            }
        } else {
            $response = $callback();
            if ($request->isMethod('GET')) {
                $etag = '"'.sha1($response->getContent() ?: '').'"';
                $response->headers->set('ETag', $etag);
            }
        }

        if ($request->isMethod('GET')) {
            $response->headers->set('Cache-Control', $ttl > 0 ? 'public, max-age='.$ttl : 'no-store');

            $ifNoneMatch = $request->headers->get('If-None-Match');
            $etag = $response->headers->get('ETag');
            if ($ifNoneMatch && $etag && trim($ifNoneMatch) === trim($etag)) {
                return response()->json(null, 304)->withHeaders([
                    'ETag' => $etag,
                    'Cache-Control' => $response->headers->get('Cache-Control'),
                ]);
            }
        }

        return $response;
    }

    private function key(Request $request): string
    {
        return 'crom.api.response.v'.$this->version().'.'.sha1($request->fullUrl().'|'.($request->header('Authorization') ?? ''));
    }

    private function store(): CacheRepository
    {
        $name = config('crom.index.cache_store');

        return $name ? Cache::store($name) : Cache::store();
    }
}
