<?php

declare(strict_types=1);

namespace Crom\Templates;

use Crom\Templates\Expressions\Expr;
use Crom\Templates\Expressions\Literal;
use Crom\Templates\Expressions\Unary;
use Crom\Templates\Expressions\Variable;
use Crom\Templates\Nodes\AssignNode;
use Crom\Templates\Nodes\IfNode;
use Crom\Templates\Nodes\Node;
use Crom\Templates\Nodes\OutputNode;
use Crom\Templates\Nodes\PairNode;
use Crom\Templates\Nodes\RecursiveNode;
use Crom\Templates\Nodes\SwitchNode;
use Crom\Templates\Nodes\TagNode;
use Crom\Templates\Nodes\TextNode;

/**
 * Turns lexer tokens into a node tree.
 *
 * A tag token is, in order of precedence: a closing tag (`/name`), a control
 * structure (if, unless, elseif, else), a recursion marker (`*recursive x*`),
 * a registered tag (`name:method params...` or `name params...`), a variable
 * pair (a bare variable with a matching closing tag), or an output expression.
 */
class Parser
{
    private const VARIABLE = '/^[A-Za-z_][A-Za-z0-9_]*(?:[:.][A-Za-z0-9_]+)*$/';

    // Method may include extra ":" segments so {{ crom:resource:products }} works.
    private const TAG_HEAD = '/^([A-Za-z_][A-Za-z0-9_]*)(?::([A-Za-z0-9_][A-Za-z0-9_.:\/-]*))?(?=\s|$)/';

    private const PARAM = '/\G\s*(:)?([A-Za-z_][A-Za-z0-9_-]*)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/';

    /** @var array<int, Token> */
    private array $tokens = [];

    private int $position = 0;

    private ?string $path = null;

    /**
     * @param  array<int, string>  $tagNames  registered tag names
     */
    public function __construct(
        private readonly ExpressionParser $expressions,
        private readonly array $tagNames,
    ) {}

    /**
     * @param  array<int, Token>  $tokens
     * @return array<int, Node>
     */
    public function parse(array $tokens, ?string $path = null): array
    {
        $this->tokens = $tokens;
        $this->position = 0;
        $this->path = $path;

        [$nodes] = $this->parseUntil([]);

        return $nodes;
    }

    /**
     * Parse nodes until one of the given closing/branch tags (or the end when $stops is empty).
     *
     * @param  array<int, string>  $stops  e.g. ['/if', 'elseif', 'else']
     * @return array{0: array<int, Node>, 1: Token|null}
     */
    private function parseUntil(array $stops, ?Token $opener = null): array
    {
        $nodes = [];

        while ($this->position < count($this->tokens)) {
            $token = $this->tokens[$this->position++];

            if ($token->type === Token::TEXT) {
                $nodes[] = $this->at(new TextNode($token->content), $token);

                continue;
            }

            $content = $token->content;
            $keyword = $this->keyword($content);

            if ($keyword !== null && in_array($keyword, $stops, true)) {
                return [$nodes, $token];
            }

            if (str_starts_with($content, '/')) {
                $this->fail('Unexpected closing tag {{ '.$content.' }}', $token);
            }

            if ($keyword === 'elseif' || $keyword === 'else') {
                $this->fail('{{ '.$keyword.' }} without a matching {{ if }}', $token);
            }

            if ($keyword === 'case' || $keyword === 'default') {
                $this->fail('{{ '.$keyword.' }} without a matching {{ switch }}', $token);
            }

            $nodes[] = $this->parseTag($token);
        }

        if ($stops !== []) {
            $this->fail('Unclosed {{ '.$opener?->content.' }}, expected {{ '.$stops[0].' }}', $opener);
        }

        return [$nodes, null];
    }

    /**
     * Control keywords or a closing tag ("/if", "/switch", "/posts") for stop matching.
     */
    private function keyword(string $content): ?string
    {
        if (str_starts_with($content, '/')) {
            return '/'.trim(substr($content, 1));
        }

        if (preg_match('/^(if|elseif|unless|switch|case|default)(?=[\s(!]|$)/', $content, $match)) {
            return $match[1];
        }

        return $content === 'else' ? 'else' : null;
    }

    private function parseTag(Token $token): Node
    {
        $content = $token->content;

        if (preg_match('/^(if|unless)(?=[\s(!])\s*(.*)$/s', $content, $match)) {
            return $this->parseIf($token, $match[1], $match[2]);
        }

        if (preg_match('/^switch(?=[\s(!])\s*(.*)$/s', $content, $match)) {
            return $this->parseSwitch($token, $match[1]);
        }

        if (preg_match('/^\$([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.+)$/s', $content, $match)) {
            return $this->at(new AssignNode($match[1], $this->expression(trim($match[2]), $token)), $token);
        }

        if (preg_match('/^\*recursive\s+([^*]+)\*$/', $content, $match)) {
            $expr = $this->expression(trim($match[1]), $token);

            if (! $expr instanceof Variable) {
                $this->fail('{{ *recursive ... * }} needs a variable name', $token);
            }

            return $this->at(new RecursiveNode($expr), $token);
        }

        if ($tag = $this->parseTagCall($token)) {
            return $tag;
        }

        if (preg_match(self::VARIABLE, $content) && $this->hasCloser($content)) {
            [$body] = $this->parseUntil(['/'.$content], $token);

            return $this->at(new PairNode(new Variable($content, preg_split('/[:.]/', $content)), $body), $token);
        }

        return $this->at(new OutputNode($this->expression($content, $token)), $token);
    }

    private function parseIf(Token $token, string $keyword, string $condition): IfNode
    {
        $branches = [];
        $expr = $this->expression($condition, $token);
        $current = $keyword === 'unless' ? new Unary('!', $expr) : $expr;
        $close = '/'.$keyword;

        while (true) {
            [$body, $stop] = $this->parseUntil([$close, 'elseif', 'else'], $token);
            $branches[] = [$current, $body];
            $stopKeyword = $this->keyword($stop->content);

            if ($stopKeyword === $close) {
                break;
            }

            if ($stopKeyword === 'else') {
                [$body] = $this->parseUntil([$close], $token);
                $branches[] = [null, $body];
                break;
            }

            $current = $this->expression(trim(substr($stop->content, strlen('elseif'))), $stop);
        }

        return $this->at(new IfNode($branches), $token);
    }

    private function parseSwitch(Token $token, string $subject): SwitchNode
    {
        $subjectExpr = $this->expression(trim($subject), $token);
        $cases = [];

        // Consume optional whitespace / text before the first case.
        [$preamble, $stop] = $this->parseUntil(['/switch', 'case', 'default'], $token);
        if ($preamble !== [] && trim(implode('', array_map(fn (Node $n) => $n instanceof TextNode ? $n->text : 'x', $preamble))) !== '') {
            $this->fail('{{ switch }} body must start with {{ case }} or {{ default }}', $token);
        }

        while ($stop !== null) {
            $stopKeyword = $this->keyword($stop->content);

            if ($stopKeyword === '/switch') {
                break;
            }

            if ($stopKeyword === 'default') {
                [$body] = $this->parseUntil(['/switch'], $stop);
                $cases[] = [null, $body];
                break;
            }

            $match = $this->expression(trim(substr($stop->content, strlen('case'))), $stop);
            [$body, $next] = $this->parseUntil(['/switch', 'case', 'default'], $stop);
            $cases[] = [$match, $body];
            $stop = $next;
        }

        if ($cases === []) {
            $this->fail('{{ switch }} needs at least one {{ case }} or {{ default }}', $token);
        }

        return $this->at(new SwitchNode($subjectExpr, $cases), $token);
    }

    private function parseTagCall(Token $token): ?TagNode
    {
        if (! preg_match(self::TAG_HEAD, $token->content, $head) || ! in_array($head[1], $this->tagNames, true)) {
            return null;
        }

        $method = $head[2] ?? null;
        $rest = substr($token->content, strlen($head[0]));
        $params = $this->parseParams($rest, $token);

        // A bare registered name without parameters is an ordinary variable
        // ({{ collection }}), unless a closing pair follows — then it is the
        // tag ({{ locales }}…{{ /locales }}), matching the documented API.
        if ($params === null) {
            return null;
        }

        if ($method === null && $params === [] && trim($rest) === '' && ! $this->hasCloser($head[0])) {
            return null;
        }

        $body = null;

        if ($this->hasCloser($head[0])) {
            [$body] = $this->parseUntil(['/'.$head[0]], $token);
        }

        return $this->at(new TagNode($head[1], $method ?: null, $params, $body), $token);
    }

    /**
     * @return array<string, Expr>|null null when the text isn't a parameter list
     */
    private function parseParams(string $source, Token $token): ?array
    {
        $params = [];
        $offset = 0;

        while (preg_match(self::PARAM, $source, $match, 0, $offset)) {
            $raw = stripcslashes(substr($match[3], 1, -1));
            $params[$match[2]] = $match[1] === ':' ? $this->expression($raw, $token) : new Literal($raw);
            $offset += strlen($match[0]);
        }

        return trim(substr($source, $offset)) === '' ? $params : null;
    }

    /**
     * Whether a closing tag for $name follows at the same nesting level.
     */
    private function hasCloser(string $name): bool
    {
        $depth = 0;

        for ($i = $this->position, $count = count($this->tokens); $i < $count; $i++) {
            $token = $this->tokens[$i];

            if ($token->type !== Token::TAG) {
                continue;
            }

            if ($token->content === $name || str_starts_with($token->content, $name.' ')) {
                $depth++;
            } elseif (str_starts_with($token->content, '/') && trim(substr($token->content, 1)) === $name) {
                if ($depth === 0) {
                    return true;
                }

                $depth--;
            }
        }

        return false;
    }

    private function expression(string $source, Token $token): Expr
    {
        return $this->expressions->parse($source, $this->path, $token->line, $token->column);
    }

    /**
     * @template T of Node
     *
     * @param  T  $node
     * @return T
     */
    private function at(Node $node, Token $token): Node
    {
        $node->line = $token->line;
        $node->column = $token->column;

        return $node;
    }

    private function fail(string $message, ?Token $token): never
    {
        throw TemplateException::at($message, $this->path, $token?->line ?? 0, $token?->column ?? 0);
    }
}
