<?php

declare(strict_types=1);

namespace Crom\Http\Middleware;

use Closure;
use Crom\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Crom-level maintenance mode (does not use artisan down).
 */
final class MaintenanceMode
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (! $this->settings->maintenanceActive()) {
            return $next($request);
        }

        $bag = $this->settings->bag('maintenance');

        if ($this->shouldBypass($request, $bag)) {
            return $next($request);
        }

        $retry = max(0, (int) ($bag['retry_after'] ?? 3600));
        $message = (string) ($bag['message'] ?? __('We will be right back.'));
        $template = trim((string) ($bag['template'] ?? ''));

        $html = $template !== ''
            ? strtr($template, [
                '{{ message }}' => e($message),
                '{{message}}' => e($message),
            ])
            : view('crom::maintenance', ['message' => $message])->render();

        return response($html, 503)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Retry-After', (string) $retry);
    }

    /**
     * @param  array<string, mixed>  $bag
     */
    private function shouldBypass(Request $request, array $bag): bool
    {
        $cpRoute = trim((string) config('crom.cp.route', 'crom'), '/');
        $path = trim($request->path(), '/');

        if ($cpRoute !== '' && ($path === $cpRoute || str_starts_with($path, $cpRoute.'/'))) {
            return true;
        }

        if (Auth::guard('crom')->check()) {
            return true;
        }

        $allowed = $bag['allowed_ips'] ?? [];
        if (is_string($allowed)) {
            $allowed = preg_split('/[\s,]+/', $allowed) ?: [];
        }
        $allowed = array_values(array_filter(array_map('trim', (array) $allowed)));

        return $allowed !== [] && in_array($request->ip(), $allowed, true);
    }
}
