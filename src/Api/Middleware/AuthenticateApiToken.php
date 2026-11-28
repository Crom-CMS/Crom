<?php

declare(strict_types=1);

namespace Crom\Api\Middleware;

use Closure;
use Crom\Api\ApiToken;
use Crom\Contracts\ApiTokenRepository;
use Crom\Contracts\UserRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve Bearer token (and optionally ?api_token= when accept_query_token is on)
 * into request attributes. Unauthenticated requests pass through — controllers
 * decide public vs token access.
 */
final class AuthenticateApiToken
{
    public const ATTR_TOKEN = 'crom.api.token';

    public const ATTR_USER = 'crom.api.user';

    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly UserRepository $users,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $this->extract($request);

        if ($plain !== null && $plain !== '') {
            $token = $this->tokens->findByPlainText($plain);

            if (! $token || $token->isExpired()) {
                return response()->json([
                    'message' => 'Invalid or expired API token.',
                ], 401);
            }

            $token->touchLastUsed();
            $this->tokens->save($token);

            $request->attributes->set(self::ATTR_TOKEN, $token);

            if ($token->userId()) {
                $user = $this->users->find($token->userId());
                if ($user) {
                    $request->attributes->set(self::ATTR_USER, $user);
                }
            }
        }

        return $next($request);
    }

    public static function token(Request $request): ?ApiToken
    {
        $token = $request->attributes->get(self::ATTR_TOKEN);

        return $token instanceof ApiToken ? $token : null;
    }

    private function extract(Request $request): ?string
    {
        $header = $request->header('Authorization');

        if (is_string($header) && preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m)) {
            return $m[1];
        }

        // Opt-in only: query tokens leak via access logs, history, and Referer.
        if (! (bool) config('crom.api.accept_query_token', false)) {
            return null;
        }

        $query = $request->query('api_token');

        return is_string($query) ? $query : null;
    }
}
