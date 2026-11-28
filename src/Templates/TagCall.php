<?php

declare(strict_types=1);

namespace Crom\Templates;

use Crom\Templates\Nodes\TagNode;

/**
 * What a tag handler receives: its method (`collection:blog` → "blog"),
 * evaluated parameters, and helpers to render its body.
 */
final class TagCall
{
    public function __construct(
        public readonly Runtime $runtime,
        public readonly TagNode $node,
        public readonly Context $context,
        public readonly array $params,
    ) {}

    public function method(): ?string
    {
        return $this->node->method;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->params) && $this->params[$key] !== null && $this->params[$key] !== '';
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->has($key) ? $this->params[$key] : $default;
    }

    public function string(string $key, string $default = ''): string
    {
        return $this->has($key) ? Runtime::stringify($this->params[$key]) : $default;
    }

    public function int(string $key, ?int $default = null): ?int
    {
        return $this->has($key) && is_numeric(Runtime::stringify($this->params[$key])) ? (int) Runtime::stringify($this->params[$key]) : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (! $this->has($key)) {
            return $default;
        }

        $value = $this->params[$key];

        return is_string($value) ? ! in_array(strtolower($value), ['false', '0', 'no', 'off'], true) : Runtime::truthy($value);
    }

    public function isPair(): bool
    {
        return $this->node->body !== null;
    }

    /**
     * Render the body once with an extra scope.
     */
    public function parse(array|object $scope = []): string
    {
        if ($this->node->body === null) {
            return '';
        }

        $this->context->push($scope);

        try {
            return $this->runtime->renderNodes($this->node->body, $this->context);
        } finally {
            $this->context->pop();
        }
    }

    /**
     * Render the body once per item (with loop variables).
     */
    public function loop(iterable $items, array $extra = []): string
    {
        return $this->node->body === null ? '' : $this->runtime->loop($items, $this->node->body, $this->context, $extra);
    }

    public function fail(string $message): never
    {
        $this->runtime->fail($message, $this->node->line, $this->node->column);
    }
}
