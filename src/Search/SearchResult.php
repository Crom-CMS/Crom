<?php

declare(strict_types=1);

namespace Crom\Search;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\HtmlString;

/**
 * A single search hit for templates / Blade.
 */
final class SearchResult implements Arrayable, \ArrayAccess
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly ?string $url,
        public readonly HtmlString $snippet,
        public readonly float $score,
        public readonly string $resultType,
        public readonly string $reference,
        public readonly string $site,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'snippet' => $this->snippet,
            'score' => $this->score,
            'result_type' => $this->resultType,
            'reference' => $this->reference,
            'site' => $this->site,
        ];
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists((string) $offset, $this->toArray());
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->toArray()[(string) $offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}

    public function __get(string $key): mixed
    {
        return $this->offsetGet($key);
    }
}
