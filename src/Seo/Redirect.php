<?php

declare(strict_types=1);

namespace Crom\Seo;

/**
 * A front-end redirect: from → to with HTTP status 301 or 302.
 */
final class Redirect
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly int $status = 301,
        public readonly bool $enabled = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $from = self::normalizeUri($data['from'] ?? null);
        $to = is_string($data['to'] ?? null) ? trim($data['to']) : '';
        if ($from === null || $to === '') {
            return null;
        }

        $status = (int) ($data['status'] ?? 301);
        if (! in_array($status, [301, 302], true)) {
            $status = 301;
        }

        return new self($from, $to, $status, ($data['enabled'] ?? true) !== false);
    }

    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'status' => $this->status,
            'enabled' => $this->enabled,
        ];
    }

    public static function normalizeUri(mixed $uri): ?string
    {
        if (! is_string($uri)) {
            return null;
        }
        $uri = '/'.trim($uri, '/');
        if ($uri !== '/' && ! preg_match('#^/[A-Za-z0-9._~/-]*$#', $uri)) {
            return null;
        }

        return $uri === '//' ? null : ($uri === '' ? '/' : $uri);
    }
}
