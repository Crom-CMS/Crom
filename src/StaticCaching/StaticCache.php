<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Crom\View\CurrentPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Orchestrates static page caching: eligibility, cacher selection, nocache fill.
 */
final class StaticCache
{
    /** Cookie set while a CP user is logged in — Apache/LiteSpeed must not serve static files when present. */
    public const BYPASS_COOKIE = 'crom_static_bypass';

    private ?Cacher $cacher = null;

    public function __construct(
        private readonly UrlToolkit $urls,
        private readonly NocacheManager $nocache,
        private readonly CurrentPage $currentPage,
    ) {}

    public function enabled(): bool
    {
        return $this->urls->enabled();
    }

    public function strategy(): ?string
    {
        return $this->urls->strategy();
    }

    public function urls(): UrlToolkit
    {
        return $this->urls;
    }

    public function nocache(): NocacheManager
    {
        return $this->nocache;
    }

    public function cacher(): Cacher
    {
        return $this->cacher ??= match ($this->strategy()) {
            'file' => app(FileCacher::class),
            default => app(ApplicationCacher::class),
        };
    }

    /**
     * Reset the resolved cacher (after flipping strategy in tests).
     */
    public function flushCacherInstance(): void
    {
        $this->cacher = null;
    }

    public function count(): int
    {
        return $this->enabled() ? $this->cacher()->count() : 0;
    }

    public function flush(): void
    {
        if ($this->enabled()) {
            $this->cacher()->flush();
            $this->nocache->flushRegions();
        }
    }

    public function forget(string $url): void
    {
        if ($this->enabled()) {
            $this->cacher()->forget($url);
        }
    }

    public function forgetMatching(string $pattern): void
    {
        if ($this->enabled()) {
            $this->cacher()->forgetMatching($pattern);
        }
    }

    public function get(Request $request): ?CachedPage
    {
        if (! $this->canAttempt($request)) {
            return null;
        }

        return $this->cacher()->get($request);
    }

    public function canAttempt(Request $request): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($request->boolean('preview')) {
            return false;
        }

        // SEO health rendering must never read or write the static cache.
        if ($request->attributes->get('crom.seo_health_scan') || app(\Crom\Seo\Health\ScanContext::class)->active()) {
            return false;
        }

        try {
            if (app(\Crom\Settings\Settings::class)->maintenanceActive()) {
                return false;
            }
        } catch (\Throwable) {
            // Settings storage unavailable.
        }

        if (Auth::guard('crom')->check()) {
            return false;
        }

        if ($this->hasFlashOrErrors($request)) {
            return false;
        }

        $path = $this->urls->requestPath($request);
        if ($this->urls->isExcludedUrl($path)) {
            return false;
        }

        if ($this->urls->cacheUrl($request) === null) {
            return false;
        }

        return true;
    }

    public function shouldStore(Request $request, SymfonyResponse $response): bool
    {
        if (! $this->canAttempt($request)) {
            return false;
        }

        if ($response->getStatusCode() !== 200) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');
        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return false;
        }

        $collection = $this->currentPage->entry()?->collectionHandle();
        if ($this->urls->isExcludedCollection($collection)) {
            return false;
        }

        // Flash may have been written during this request (unlikely for GET) —
        // and re-check in case the session was mutated while rendering.
        if ($this->hasFlashOrErrors($request)) {
            return false;
        }

        return true;
    }

    /**
     * Flash messages / validation errors are per-visitor and must never be cached
     * or served from cache (form success after redirect, etc.).
     */
    public function hasFlashOrErrors(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $session = $request->session();

        if ($session->get('errors')) {
            return true;
        }

        $flashed = $session->get('_flash.old', []);

        return is_array($flashed) && $flashed !== [];
    }

    public function store(Request $request, string $html): void
    {
        $regionIds = $this->nocache->pendingIds();
        $this->nocache->persistPending();

        // File strategy keeps placeholders + client script on disk.
        $toStore = $this->strategy() === 'file' && $regionIds !== []
            ? $this->nocache->ensureClientScript($html)
            : $html;

        $this->cacher()->put($request, $toStore, $regionIds);
    }

    public function toResponse(CachedPage $page): Response
    {
        // Laravel always fills placeholders when it serves the page (app hits, file hits
        // before Apache is configured, warm command, tests). Apache-served files rely on JS.
        $html = $this->nocache->replace($page->html);

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Crom-Static', 'hit');
    }
}
