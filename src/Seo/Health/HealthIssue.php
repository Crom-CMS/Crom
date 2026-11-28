<?php

declare(strict_types=1);

namespace Crom\Seo\Health;

/**
 * One SEO health finding.
 *
 * @phpstan-type IssueArray array{
 *     id: string,
 *     check: string,
 *     severity: string,
 *     site: string,
 *     title: string,
 *     message: string,
 *     url: ?string,
 *     edit_url: ?string,
 *     meta: array<string, mixed>,
 * }
 */
final class HealthIssue
{
    public const SEVERITY_ERROR = 'error';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_INFO = 'info';

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $id,
        public readonly string $check,
        public readonly string $severity,
        public readonly string $site,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly ?string $editUrl = null,
        public readonly array $meta = [],
    ) {}

    /**
     * @return IssueArray
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'check' => $this->check,
            'severity' => $this->severity,
            'site' => $this->site,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'edit_url' => $this->editUrl,
            'meta' => $this->meta,
        ];
    }

    /**
     * @param  IssueArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['id'] ?? ''),
            (string) ($data['check'] ?? ''),
            (string) ($data['severity'] ?? self::SEVERITY_WARNING),
            (string) ($data['site'] ?? 'default'),
            (string) ($data['title'] ?? ''),
            (string) ($data['message'] ?? ''),
            isset($data['url']) ? (string) $data['url'] : null,
            isset($data['edit_url']) ? (string) $data['edit_url'] : (isset($data['editUrl']) ? (string) $data['editUrl'] : null),
            is_array($data['meta'] ?? null) ? $data['meta'] : [],
        );
    }

    public static function makeId(string $check, string $site, string $reference, string $detail = ''): string
    {
        return sha1($check.'|'.$site.'|'.$reference.'|'.$detail);
    }
}
