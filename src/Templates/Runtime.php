<?php

declare(strict_types=1);

namespace Crom\Templates;

use ArrayAccess;
use Countable;
use Crom\Content\Augmented;
use Crom\Content\Entry;
use Crom\Fieldtypes\Option;
use Crom\Templates\Nodes\Node;
use Crom\Templates\Nodes\TagNode;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Enumerable;
use Stringable;
use Throwable;
use Traversable;

/**
 * Evaluates parsed templates.
 */
class Runtime
{
    /** @var array<int, string|null> file being rendered (for error messages) */
    private array $files = [];

    /** @var array<int, array<int, Node>> bodies of the loops being rendered (for recursion) */
    private array $loops = [];

    public function __construct(
        private readonly TemplateCache $cache,
        private readonly TagRegistry $tags,
        private readonly ModifierRegistry $modifiers,
        private readonly Factory $views,
    ) {}

    public function renderFile(string $path, Context $context): string
    {
        return $this->withFile($path, fn () => $this->renderNodes($this->cache->load($path), $context));
    }

    public function renderString(string $source, array $data = []): string
    {
        return $this->withFile(null, fn () => $this->renderNodes($this->cache->parse($source), new Context($data)));
    }

    /**
     * @param  array<int, Node>  $nodes
     */
    public function renderNodes(array $nodes, Context $context): string
    {
        $output = '';

        foreach ($nodes as $node) {
            $output .= $node->render($this, $context);
        }

        return $output;
    }

    /**
     * Render a view by name inside the current context (partials). Crom templates
     * share the context directly; other engines get the flattened data.
     */
    public function renderView(string $name, Context $context, array $scope = []): string
    {
        $path = $this->views->getFinder()->find($name);

        if (str_ends_with($path, '.crom.html')) {
            $context = $context->fork();
            $context->push($scope);

            return $this->renderFile($path, $context);
        }

        return $this->views->make($name, array_merge($context->all(), $scope))->render();
    }

    public function viewExists(string $name): bool
    {
        return $this->views->exists($name);
    }

    public function views(): Factory
    {
        return $this->views;
    }

    public function output(mixed $value): string
    {
        return match (true) {
            $value === null, $value === false => '',
            $value === true => '1',
            is_string($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            is_int($value), is_float($value) => (string) $value,
            $value instanceof Htmlable => $value->toHtml(),
            $value instanceof Stringable, is_object($value) && method_exists($value, '__toString') => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            default => '',
        };
    }

    /**
     * Read one path segment from a value.
     */
    public function access(mixed $value, string $segment): mixed
    {
        if (is_array($value)) {
            return $value[$segment] ?? null;
        }

        if ($value instanceof Enumerable) {
            return $value->get(ctype_digit($segment) ? (int) $segment : $segment);
        }

        if ($value instanceof Augmented) {
            return $value->get($segment);
        }

        if ($value instanceof ArrayAccess) {
            return $value->offsetExists($segment) ? $value[$segment] : null;
        }

        if (is_object($value) && isset($value->{$segment})) {
            return $value->{$segment};
        }

        return null;
    }

    public function modify(mixed $value, string $name, array $arguments, int $line, int $column): mixed
    {
        $modifier = $this->modifiers->get($name);

        if ($modifier === null) {
            $this->fail('Unknown modifier "'.$name.'"', $line, $column);
        }

        return $modifier($value, $arguments);
    }

    /**
     * Body of a variable pair: loop lists, scope into arrays/objects, render once for other truthy values.
     *
     * @param  array<int, Node>  $body
     */
    public function renderPair(mixed $value, array $body, Context $context): string
    {
        if (self::isList($value)) {
            return $this->loop($value, $body, $context);
        }

        if (! self::truthy($value)) {
            return '';
        }

        $context->push(self::isScope($value) ? $value : ['value' => $value]);

        try {
            return $this->renderNodes($body, $context);
        } finally {
            $context->pop();
        }
    }

    /**
     * Render $body once per item with loop variables: index (0-based), count (1-based),
     * first, last, total_results. Scalar items are available as `value`.
     *
     * @param  iterable<mixed>  $items
     * @param  array<int, Node>  $body
     */
    public function loop(iterable $items, array $body, Context $context, array $extra = []): string
    {
        $items = $items instanceof Enumerable ? $items->values()->all() : (is_array($items) ? array_values($items) : iterator_to_array($items, false));
        $total = count($items);
        $output = '';
        $this->loops[] = $body;

        try {
            foreach ($items as $index => $item) {
                $isScope = self::isScope($item);
                $meta = $extra + [
                    'index' => $index,
                    'count' => $index + 1,
                    'first' => $index === 0,
                    'last' => $index === $total - 1,
                    'total_results' => $total,
                ];

                if ($isScope) {
                    $context->push($item);
                } else {
                    $meta['value'] = $item;
                }

                $context->push($meta);

                try {
                    $output .= $this->renderNodes($body, $context);
                } finally {
                    $context->pop();

                    if ($isScope) {
                        $context->pop();
                    }
                }
            }
        } finally {
            array_pop($this->loops);
        }

        return $output;
    }

    public function recurse(mixed $items, Context $context, int $line, int $column): string
    {
        $body = end($this->loops);

        if ($body === false) {
            $this->fail('{{ *recursive ... * }} used outside of a loop', $line, $column);
        }

        return self::isList($items) ? $this->loop($items, $body, $context) : '';
    }

    public function callTag(TagNode $node, Context $context): string
    {
        $handler = $this->tags->get($node->name);
        $params = [];

        foreach ($node->params as $key => $expr) {
            $params[$key] = $expr->evaluate($this, $context);
        }

        try {
            $result = $handler(new TagCall($this, $node, $context, $params));
        } catch (TemplateException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new TemplateException('Error in {{ '.$node->name.($node->method ? ':'.$node->method : '').' }}: '.$e->getMessage(), $this->currentFile(), $node->line, $node->column);
        }

        if ($result === null || $result === false) {
            return '';
        }

        if (is_string($result)) {
            return $result;
        }

        if ($result instanceof Htmlable) {
            return $result->toHtml();
        }

        if ($node->body !== null) {
            return $this->renderPair($result, $node->body, $context);
        }

        return is_scalar($result) ? (string) $result : '';
    }

    public function fail(string $message, int $line = 0, int $column = 0): never
    {
        throw TemplateException::at($message, $this->currentFile(), $line, $column);
    }

    public function currentFile(): ?string
    {
        return $this->files === [] ? null : end($this->files);
    }

    private function withFile(?string $path, callable $callback): string
    {
        $this->files[] = $path;

        try {
            return $callback();
        } finally {
            array_pop($this->files);
        }
    }

    public static function isList(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [] && array_is_list($value);
        }

        return $value instanceof Enumerable
            || ($value instanceof Traversable && ! $value instanceof Augmented && ! $value instanceof ArrayAccess)
            || $value instanceof Paginator;
    }

    private static function isScope(mixed $value): bool
    {
        return is_array($value) || (is_object($value) && ! $value instanceof Option && ! $value instanceof Htmlable && ! $value instanceof DateTimeInterface);
    }

    public static function truthy(mixed $value): bool
    {
        return match (true) {
            $value === null, $value === false, $value === '', $value === '0', $value === 0, $value === 0.0, $value === [] => false,
            $value instanceof Htmlable => trim($value->toHtml()) !== '',
            $value instanceof Option => self::truthy($value->value),
            $value instanceof Countable => count($value) > 0,
            default => true,
        };
    }

    public static function isBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === []
            || ($value instanceof Htmlable && trim($value->toHtml()) === '')
            || ($value instanceof Countable && ! $value instanceof Entry && count($value) === 0);
    }

    public static function equals(mixed $left, mixed $right): bool
    {
        return self::scalar($left) == self::scalar($right);
    }

    public static function compare(mixed $left, mixed $right): int
    {
        $left = self::scalar($left);
        $right = self::scalar($right);

        if (is_numeric($left) && is_numeric($right)) {
            return $left <=> $right;
        }

        return strcmp((string) $left, (string) $right);
    }

    public static function number(mixed $value): int|float
    {
        $value = self::scalar($value);

        return is_numeric($value) ? $value + 0 : 0;
    }

    public static function stringify(mixed $value): string
    {
        $value = self::scalar($value);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Reduce objects to comparable scalars (options to their value, dates to timestamps, HTML to text).
     */
    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Option => $value->value,
            $value instanceof DateTimeInterface => $value->getTimestamp(),
            $value instanceof Htmlable => $value->toHtml(),
            $value instanceof Stringable, is_object($value) && method_exists($value, '__toString') => (string) $value,
            default => $value,
        };
    }
}
