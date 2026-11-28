<?php

declare(strict_types=1);

namespace Crom\Templates;

/**
 * Splits template source into text and tag tokens.
 *
 *  - `{{ ... }}`             tag
 *  - `{{# ... #}}`           comment (dropped)
 *  - `@{{`                   a literal "{{"
 *  - `{{ noparse }}...{{ /noparse }}`  kept as text
 */
class Lexer
{
    private string $source;

    private ?string $path;

    private int $length;

    /**
     * @return array<int, Token>
     */
    public function tokenize(string $source, ?string $path = null): array
    {
        $this->source = $source;
        $this->path = $path;
        $this->length = strlen($source);

        $tokens = [];
        $text = '';
        $textStart = 0;
        $offset = 0;

        while ($offset < $this->length) {
            $open = strpos($source, '{{', $offset);

            if ($open === false) {
                $text .= substr($source, $offset);
                break;
            }

            if ($open > 0 && $source[$open - 1] === '@') {
                $text .= substr($source, $offset, $open - $offset - 1).'{{';
                $offset = $open + 2;

                continue;
            }

            $text .= substr($source, $offset, $open - $offset);

            if (substr($source, $open, 3) === '{{#') {
                $end = strpos($source, '#}}', $open + 3);

                if ($end === false) {
                    $this->fail('Unclosed comment', $open);
                }

                $offset = $end + 3;

                continue;
            }

            $close = $this->findClose($open + 2);
            $content = trim(substr($source, $open + 2, $close - $open - 2));

            if ($content === 'noparse') {
                $end = $this->findNoparseEnd($close + 2, $open);
                $text .= substr($source, $close + 2, $end['start'] - $close - 2);
                $offset = $end['after'];

                continue;
            }

            if ($text !== '') {
                [$line, $column] = $this->position($textStart);
                $tokens[] = new Token(Token::TEXT, $text, $line, $column);
                $text = '';
            }

            [$line, $column] = $this->position($open);
            $tokens[] = new Token(Token::TAG, $content, $line, $column);
            $offset = $close + 2;
            $textStart = $offset;
        }

        if ($text !== '') {
            [$line, $column] = $this->position($textStart);
            $tokens[] = new Token(Token::TEXT, $text, $line, $column);
        }

        return $tokens;
    }

    /**
     * Offset of the "}}" closing the tag, skipping over quoted strings.
     */
    private function findClose(int $offset): int
    {
        $quote = null;
        $start = $offset - 2;

        for ($i = $offset; $i < $this->length; $i++) {
            $char = $this->source[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '}' && ($this->source[$i + 1] ?? '') === '}') {
                return $i;
            } elseif ($char === '{' && ($this->source[$i + 1] ?? '') === '{') {
                $this->fail('Unclosed tag (found "{{" before "}}")', $start);
            }
        }

        $this->fail($quote ? 'Unclosed string in tag' : 'Unclosed tag, expected "}}"', $start);
    }

    /**
     * @return array{start: int, after: int}
     */
    private function findNoparseEnd(int $offset, int $openedAt): array
    {
        if (preg_match('/\{\{\s*\/noparse\s*\}\}/', $this->source, $match, PREG_OFFSET_CAPTURE, $offset)) {
            return ['start' => $match[0][1], 'after' => $match[0][1] + strlen($match[0][0])];
        }

        $this->fail('Unclosed {{ noparse }}', $openedAt);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function position(int $offset): array
    {
        $before = substr($this->source, 0, $offset);
        $line = substr_count($before, "\n") + 1;
        $lastNewline = strrpos($before, "\n");

        return [$line, $lastNewline === false ? $offset + 1 : $offset - $lastNewline];
    }

    private function fail(string $message, int $offset): never
    {
        [$line, $column] = $this->position($offset);

        throw TemplateException::at($message, $this->path, $line, $column);
    }
}
