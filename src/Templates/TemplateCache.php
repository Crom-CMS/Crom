<?php

declare(strict_types=1);

namespace Crom\Templates;

use Crom\Support\Files;
use Crom\Templates\Expressions\Access;
use Crom\Templates\Expressions\Binary;
use Crom\Templates\Expressions\Literal;
use Crom\Templates\Expressions\ModifierCall;
use Crom\Templates\Expressions\Ternary;
use Crom\Templates\Expressions\Unary;
use Crom\Templates\Expressions\Variable;
use Crom\Templates\Nodes\IfNode;
use Crom\Templates\Nodes\Node;
use Crom\Templates\Nodes\OutputNode;
use Crom\Templates\Nodes\PairNode;
use Crom\Templates\Nodes\RecursiveNode;
use Crom\Templates\Nodes\TagNode;
use Crom\Templates\Nodes\TextNode;

/**
 * Parses templates and caches their node trees, in memory and as serialized
 * files keyed by template path, modification time and the registered tag names.
 */
class TemplateCache
{
    private const NODE_CLASSES = [
        TextNode::class, OutputNode::class, IfNode::class, PairNode::class, RecursiveNode::class, TagNode::class, Nodes\SwitchNode::class, Nodes\AssignNode::class,
        Literal::class, Variable::class, Unary::class, Binary::class, Ternary::class, ModifierCall::class, Access::class,
    ];

    /** @var array<string, array{0: int, 1: array<int, Node>}> */
    private array $memory = [];

    public function __construct(
        private readonly TagRegistry $tags,
        private readonly ?string $directory,
    ) {}

    /**
     * @return array<int, Node>
     */
    public function load(string $path): array
    {
        clearstatcache(true, $path);
        $mtime = (int) @filemtime($path);

        if (isset($this->memory[$path]) && $this->memory[$path][0] === $mtime) {
            return $this->memory[$path][1];
        }

        $cacheFile = $this->cacheFile($path);
        $nodes = $cacheFile ? $this->readCache($cacheFile, $mtime) : null;

        if ($nodes === null) {
            $source = @file_get_contents($path);

            if ($source === false) {
                throw new TemplateException("Template [{$path}] could not be read.");
            }

            $nodes = $this->parse($source, $path);

            if ($cacheFile) {
                $this->writeCache($cacheFile, $mtime, $nodes);
            }
        }

        $this->memory[$path] = [$mtime, $nodes];

        return $nodes;
    }

    /**
     * @return array<int, Node>
     */
    public function parse(string $source, ?string $path = null): array
    {
        $parser = new Parser(new ExpressionParser, $this->tags->names());

        return $parser->parse((new Lexer)->tokenize($source, $path), $path);
    }

    public function clear(): int
    {
        $this->memory = [];

        if (! $this->directory || ! is_dir($this->directory)) {
            return 0;
        }

        $files = glob($this->directory.'/*.ast') ?: [];

        foreach ($files as $file) {
            @unlink($file);
        }

        return count($files);
    }

    private function cacheFile(string $path): ?string
    {
        if (! $this->directory) {
            return null;
        }

        return $this->directory.'/'.md5($path.'|'.implode(',', $this->tags->names())).'.ast';
    }

    /**
     * @return array<int, Node>|null
     */
    private function readCache(string $file, int $mtime): ?array
    {
        $contents = @file_get_contents($file);

        if ($contents === false) {
            return null;
        }

        $data = @unserialize($contents, ['allowed_classes' => self::NODE_CLASSES]);

        return is_array($data) && ($data['mtime'] ?? null) === $mtime && is_array($data['nodes'] ?? null) ? $data['nodes'] : null;
    }

    private function writeCache(string $file, int $mtime, array $nodes): void
    {
        try {
            Files::atomicWrite($file, serialize(['mtime' => $mtime, 'nodes' => $nodes]));

            if (! is_file($ignore = dirname($file).'/.gitignore')) {
                file_put_contents($ignore, "*\n!.gitignore\n");
            }
        } catch (\Throwable) {
            // An unwritable cache directory only costs re-parsing.
        }
    }
}
