<?php

declare(strict_types=1);

namespace Crom\Templates;

use Crom\Templates\Expressions\Access;
use Crom\Templates\Expressions\Binary;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Expressions\Literal;
use Crom\Templates\Expressions\ModifierCall;
use Crom\Templates\Expressions\Ternary;
use Crom\Templates\Expressions\Unary;
use Crom\Templates\Expressions\Variable;

/**
 * Parses expressions such as `title | upper`, `count > 3 && featured`, `a ?? 'b'`.
 *
 * Precedence, loosest first: `? :`, `?:` / `??`, `||` / or, `&&` / and,
 * `==` / `!=`, comparisons, `+ - ~`, `* / %`, unary `!` / not / `-`,
 * modifiers (`| name(args)`), then literals, variables and parentheses.
 */
class ExpressionParser
{
    private const PATTERN = '/\s*(?:
        (?<string>"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')
        |(?<number>\d+(?:\.\d+)?)
        |(?<name>[A-Za-z_][A-Za-z0-9_]*(?:[:.][A-Za-z0-9_]+)*)
        |(?<op>\?\?|\?:|==|!=|>=|<=|&&|\|\||[><!+\-*\/%~?:(),|])
    )/Ax';

    private const BINARY = [
        '||' => 3, 'or' => 3,
        '&&' => 4, 'and' => 4,
        '==' => 5, '!=' => 5,
        '<' => 6, '>' => 6, '<=' => 6, '>=' => 6,
        '+' => 7, '-' => 7, '~' => 7,
        '*' => 8, '/' => 8, '%' => 8,
    ];

    /** @var array<int, array{type: string, value: string, offset: int}> */
    private array $tokens = [];

    private int $position = 0;

    private string $source = '';

    private ?string $path = null;

    private int $line = 0;

    private int $column = 0;

    public function parse(string $source, ?string $path = null, int $line = 0, int $column = 0): Expr
    {
        $this->source = $source;
        $this->path = $path;
        $this->line = $line;
        $this->column = $column;
        $this->tokens = $this->tokenize($source);
        $this->position = 0;

        if ($this->tokens === []) {
            $this->fail('Empty expression');
        }

        $expr = $this->parseTernary();

        if ($this->peek() !== null) {
            $this->fail('Unexpected "'.$this->peek()['value'].'"');
        }

        return $expr;
    }

    /**
     * @return array<int, array{type: string, value: string, offset: int}>
     */
    private function tokenize(string $source): array
    {
        $tokens = [];
        $offset = 0;
        $length = strlen($source);

        while ($offset < $length) {
            if (trim(substr($source, $offset)) === '') {
                break;
            }

            if (! preg_match(self::PATTERN, $source, $match, 0, $offset)) {
                $this->fail('Unexpected character "'.trim(substr($source, $offset, 1) ?: substr(ltrim(substr($source, $offset)), 0, 1)).'"');
            }

            foreach (['string', 'number', 'name', 'op'] as $type) {
                if (isset($match[$type]) && $match[$type] !== '') {
                    $tokens[] = ['type' => $type, 'value' => $match[$type], 'offset' => $offset];
                    break;
                }
            }

            $offset += strlen($match[0]);
        }

        return $tokens;
    }

    private function parseTernary(): Expr
    {
        $condition = $this->parseCoalesce();

        if ($this->acceptOp('?')) {
            $then = $this->parseTernary();
            $this->expectOp(':');

            return new Ternary($condition, $then, $this->parseTernary());
        }

        return $condition;
    }

    private function parseCoalesce(): Expr
    {
        $left = $this->parseBinary(3);

        foreach (['??', '?:'] as $operator) {
            if ($this->acceptOp($operator)) {
                return new Binary($operator, $left, $this->parseCoalesce());
            }
        }

        return $left;
    }

    private function parseBinary(int $minPrecedence): Expr
    {
        $left = $this->parseUnary();

        while (($operator = $this->binaryOperator()) !== null && self::BINARY[$operator] >= $minPrecedence) {
            $this->position++;
            $right = $this->parseBinary(self::BINARY[$operator] + 1);
            $left = new Binary(match ($operator) {
                'and' => '&&',
                'or' => '||',
                default => $operator,
            }, $left, $right);
        }

        return $left;
    }

    private function binaryOperator(): ?string
    {
        $token = $this->peek();

        if ($token === null || ! in_array($token['type'], ['op', 'name'], true)) {
            return null;
        }

        return isset(self::BINARY[$token['value']]) ? $token['value'] : null;
    }

    private function parseUnary(): Expr
    {
        if ($this->acceptOp('!') || $this->acceptName('not')) {
            return new Unary('!', $this->parseUnary());
        }

        if ($this->acceptOp('-')) {
            return new Unary('-', $this->parseUnary());
        }

        return $this->parseModifiers($this->parsePrimary());
    }

    private function parseModifiers(Expr $subject): Expr
    {
        while ($this->acceptOp('|')) {
            $token = $this->next();

            if ($token === null || $token['type'] !== 'name') {
                $this->fail('Expected a modifier name after "|"');
            }

            $segments = preg_split('/[:.]/', $token['value']);
            $name = array_shift($segments);
            $arguments = [];

            if ($this->acceptOp('(')) {
                if (! $this->acceptOp(')')) {
                    do {
                        $arguments[] = $this->parseTernary();
                    } while ($this->acceptOp(','));

                    $this->expectOp(')');
                }
            }

            $subject = new ModifierCall($subject, $name, $arguments, $this->line, $this->column);

            if ($segments !== []) {
                $subject = new Access($subject, $segments);
            }
        }

        return $subject;
    }

    private function parsePrimary(): Expr
    {
        $token = $this->next();

        if ($token === null) {
            $this->fail('Unexpected end of expression');
        }

        if ($token['type'] === 'op' && $token['value'] === '(') {
            $expr = $this->parseTernary();
            $this->expectOp(')');

            return $expr;
        }

        return match ($token['type']) {
            'string' => new Literal(stripcslashes(substr($token['value'], 1, -1))),
            'number' => new Literal(str_contains($token['value'], '.') ? (float) $token['value'] : (int) $token['value']),
            'name' => match (strtolower($token['value'])) {
                'true' => new Literal(true),
                'false' => new Literal(false),
                'null' => new Literal(null),
                default => new Variable($token['value'], preg_split('/[:.]/', $token['value'])),
            },
            default => $this->fail('Unexpected "'.$token['value'].'"'),
        };
    }

    /**
     * @return array{type: string, value: string, offset: int}|null
     */
    private function peek(): ?array
    {
        return $this->tokens[$this->position] ?? null;
    }

    /**
     * @return array{type: string, value: string, offset: int}|null
     */
    private function next(): ?array
    {
        return $this->tokens[$this->position++] ?? null;
    }

    private function acceptOp(string $operator): bool
    {
        $token = $this->peek();

        if ($token !== null && $token['type'] === 'op' && $token['value'] === $operator) {
            $this->position++;

            return true;
        }

        return false;
    }

    private function acceptName(string $name): bool
    {
        $token = $this->peek();

        if ($token !== null && $token['type'] === 'name' && $token['value'] === $name) {
            $this->position++;

            return true;
        }

        return false;
    }

    private function expectOp(string $operator): void
    {
        if (! $this->acceptOp($operator)) {
            $this->fail('Expected "'.$operator.'"');
        }
    }

    private function fail(string $message): never
    {
        throw TemplateException::at($message.' in expression "'.trim($this->source).'"', $this->path, $this->line, $this->column);
    }
}
