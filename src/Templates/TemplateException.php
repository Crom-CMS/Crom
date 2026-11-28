<?php

declare(strict_types=1);

namespace Crom\Templates;

use RuntimeException;

/**
 * A syntax or runtime error in a Crom template, with its location.
 */
class TemplateException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $templatePath = null,
        public readonly int $templateLine = 0,
        public readonly int $templateColumn = 0,
    ) {
        parent::__construct($this->format($message));
    }

    public static function at(string $message, ?string $path, int $line, int $column): self
    {
        return new self($message, $path, $line, $column);
    }

    private function format(string $message): string
    {
        if ($this->templateLine === 0) {
            return $message;
        }

        return sprintf('%s in %s on line %d, column %d.', rtrim($message, '.'), $this->templatePath ?? 'template', $this->templateLine, $this->templateColumn);
    }
}
