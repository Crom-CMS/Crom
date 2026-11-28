<?php

declare(strict_types=1);

namespace Crom\Git;

/**
 * One content mutation queued for a batched post-response commit.
 */
final class PendingChange
{
    public function __construct(
        public readonly string $action,
        public readonly string $type,
        public readonly string $title,
        public readonly string $user,
    ) {}

    public function message(string $template): string
    {
        return strtr($template, [
            '{action}' => $this->action,
            '{type}' => $this->type,
            '{title}' => $this->title,
            '{user}' => $this->user,
        ]);
    }
}
