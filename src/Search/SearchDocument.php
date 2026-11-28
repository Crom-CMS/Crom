<?php

declare(strict_types=1);

namespace Crom\Search;

/**
 * One indexable document (entry or term).
 */
final class SearchDocument
{
    /**
     * @param  array<string, string>  $fields  field handle => plain text
     */
    public function __construct(
        public readonly string $id,
        public readonly string $site,
        public readonly string $resultType,
        public readonly string $title,
        public readonly ?string $url,
        public readonly array $fields,
        public readonly string $reference,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'site' => $this->site,
            'result_type' => $this->resultType,
            'title' => $this->title,
            'url' => $this->url,
            'fields' => $this->fields,
            'reference' => $this->reference,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            (string) ($data['site'] ?? 'default'),
            (string) ($data['result_type'] ?? 'entry'),
            (string) ($data['title'] ?? ''),
            isset($data['url']) ? (string) $data['url'] : null,
            (array) ($data['fields'] ?? []),
            (string) ($data['reference'] ?? $data['id']),
        );
    }
}
