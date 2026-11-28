<?php

declare(strict_types=1);

namespace Crom\Import\WordPress;

use XMLReader;

/**
 * Streaming WXR reader. Disables external entities (XXE) and never loads the
 * whole document into memory.
 */
final class WxRReader
{
    /**
     * @return \Generator<int, array{type: string, data: array<string, mixed>}>
     */
    public function items(string $path): \Generator
    {
        if (! is_file($path)) {
            throw new \InvalidArgumentException("WXR file not found: {$path}");
        }

        $this->disableExternalEntities();

        $reader = new XMLReader;
        $opened = @$reader->open($path, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($opened !== true) {
            throw new \RuntimeException(__('Could not open the WordPress export XML.'));
        }

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($reader->localName === 'author' && ($reader->prefix === 'wp' || $reader->namespaceURI === 'http://wordpress.org/export/1.2/')) {
                    $xml = $reader->readOuterXml();
                    $data = $this->simpleXml($xml);
                    if ($data !== null) {
                        yield ['type' => 'author', 'data' => $this->authorFrom($data)];
                    }

                    continue;
                }

                if ($reader->localName === 'category' && $reader->prefix === 'wp') {
                    // channel-level category definition
                    $xml = $reader->readOuterXml();
                    $data = $this->simpleXml($xml);
                    if ($data !== null) {
                        yield ['type' => 'category_def', 'data' => $this->termDefFrom($data, 'category')];
                    }

                    continue;
                }

                if ($reader->localName === 'tag' && $reader->prefix === 'wp') {
                    $xml = $reader->readOuterXml();
                    $data = $this->simpleXml($xml);
                    if ($data !== null) {
                        yield ['type' => 'tag_def', 'data' => $this->termDefFrom($data, 'post_tag')];
                    }

                    continue;
                }

                if ($reader->name === 'item') {
                    $xml = $reader->readOuterXml();
                    $data = $this->simpleXml($xml);
                    if ($data !== null) {
                        yield ['type' => 'item', 'data' => $this->itemFrom($data)];
                    }
                }
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Dry-run counts without writing.
     *
     * @return array{authors: int, posts: int, pages: int, attachments: int, categories: int, tags: int, has_wpml: bool, has_polylang: bool}
     */
    public function summarize(string $path): array
    {
        $summary = [
            'authors' => 0,
            'posts' => 0,
            'pages' => 0,
            'attachments' => 0,
            'categories' => 0,
            'tags' => 0,
            'has_wpml' => false,
            'has_polylang' => false,
        ];

        foreach ($this->items($path) as $row) {
            if ($row['type'] === 'author') {
                $summary['authors']++;
            } elseif ($row['type'] === 'category_def') {
                $summary['categories']++;
            } elseif ($row['type'] === 'tag_def') {
                $summary['tags']++;
            } elseif ($row['type'] === 'item') {
                $type = (string) ($row['data']['post_type'] ?? 'post');
                if ($type === 'post') {
                    $summary['posts']++;
                } elseif ($type === 'page') {
                    $summary['pages']++;
                } elseif ($type === 'attachment') {
                    $summary['attachments']++;
                }
                foreach ($row['data']['meta'] ?? [] as $key => $_) {
                    $k = (string) $key;
                    if (str_starts_with($k, '_icl_') || str_starts_with($k, 'wpml_') || $k === '_wpml_media') {
                        $summary['has_wpml'] = true;
                    }
                    if (str_starts_with($k, 'pll_') || $k === 'locale') {
                        $summary['has_polylang'] = true;
                    }
                }
            }
        }

        return $summary;
    }

    private function disableExternalEntities(): void
    {
        if (function_exists('libxml_set_external_entity_loader')) {
            libxml_set_external_entity_loader(static fn () => null);
        }
    }

    private function simpleXml(string $xml): ?\SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $el = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($el === false) {
                return null;
            }

            return $el;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function authorFrom(\SimpleXMLElement $el): array
    {
        $ns = $el->children('wp', true);

        return [
            'id' => (string) ($ns->author_id ?? ''),
            'login' => (string) ($ns->author_login ?? ''),
            'email' => (string) ($ns->author_email ?? ''),
            'display_name' => (string) ($ns->author_display_name ?? ''),
            'first_name' => (string) ($ns->author_first_name ?? ''),
            'last_name' => (string) ($ns->author_last_name ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function termDefFrom(\SimpleXMLElement $el, string $taxonomy): array
    {
        $ns = $el->children('wp', true);
        if ($taxonomy === 'category') {
            return [
                'taxonomy' => 'category',
                'slug' => (string) ($ns->category_nicename ?? ''),
                'name' => (string) ($ns->cat_name ?? ''),
                'parent' => (string) ($ns->category_parent ?? ''),
            ];
        }

        return [
            'taxonomy' => 'post_tag',
            'slug' => (string) ($ns->tag_slug ?? ''),
            'name' => (string) ($ns->tag_name ?? ''),
            'parent' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function itemFrom(\SimpleXMLElement $el): array
    {
        $wp = $el->children('wp', true);
        $content = $el->children('content', true);
        $excerpt = $el->children('excerpt', true);
        $dc = $el->children('dc', true);

        $meta = [];
        foreach ($wp->postmeta ?? [] as $postmeta) {
            $key = (string) ($postmeta->meta_key ?? '');
            $value = (string) ($postmeta->meta_value ?? '');
            if ($key !== '') {
                $meta[$key] = $value;
            }
        }

        $categories = [];
        $tags = [];
        foreach ($el->category ?? [] as $cat) {
            $domain = (string) ($cat['domain'] ?? 'category');
            $nicename = (string) ($cat['nicename'] ?? '');
            $label = trim((string) $cat);
            if ($domain === 'post_tag' || $domain === 'tag') {
                $tags[] = ['slug' => $nicename ?: \Illuminate\Support\Str::slug($label), 'name' => $label];
            } else {
                $categories[] = ['slug' => $nicename ?: \Illuminate\Support\Str::slug($label), 'name' => $label];
            }
        }

        return [
            'title' => (string) ($el->title ?? ''),
            'link' => (string) ($el->link ?? ''),
            'pubDate' => (string) ($el->pubDate ?? ''),
            'creator' => (string) ($dc->creator ?? ''),
            'guid' => (string) ($el->guid ?? ''),
            'description' => (string) ($el->description ?? ''),
            'content' => (string) ($content->encoded ?? ''),
            'excerpt' => (string) ($excerpt->encoded ?? ''),
            'post_id' => (string) ($wp->post_id ?? ''),
            'post_date' => (string) ($wp->post_date ?? ''),
            'post_date_gmt' => (string) ($wp->post_date_gmt ?? ''),
            'post_name' => (string) ($wp->post_name ?? ''),
            'status' => (string) ($wp->status ?? 'publish'),
            'post_parent' => (string) ($wp->post_parent ?? '0'),
            'menu_order' => (int) ($wp->menu_order ?? 0),
            'post_type' => (string) ($wp->post_type ?? 'post'),
            'is_sticky' => (string) ($wp->is_sticky ?? '0'),
            'attachment_url' => (string) ($wp->attachment_url ?? ''),
            'meta' => $meta,
            'categories' => $categories,
            'tags' => $tags,
        ];
    }
}
