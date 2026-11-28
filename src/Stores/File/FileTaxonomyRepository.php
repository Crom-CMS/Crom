<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Taxonomy;
use Crom\Contracts\TaxonomyRepository;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Taxonomy definitions stored as content/taxonomies/{handle}.yaml.
 */
class FileTaxonomyRepository implements TaxonomyRepository
{
    /** @var Collection<string, Taxonomy>|null */
    private ?Collection $taxonomies = null;

    public function __construct(private readonly string $contentPath) {}

    public function all(): Collection
    {
        return $this->taxonomies ??= (new Collection(glob($this->directory().'/*.yaml') ?: []))
            ->mapWithKeys(fn (string $file) => [
                basename($file, '.yaml') => Taxonomy::make(basename($file, '.yaml'), (array) Yaml::parseFile($file)),
            ])
            ->sortBy(fn (Taxonomy $taxonomy) => $taxonomy->title());
    }

    public function find(string $handle): ?Taxonomy
    {
        return $this->all()->get($handle);
    }

    public function save(Taxonomy $taxonomy): Taxonomy
    {
        Files::atomicWrite($this->directory().'/'.Files::safeHandle($taxonomy->handle()).'.yaml', Yaml::dump($taxonomy->config()));
        $this->taxonomies = null;

        return $taxonomy;
    }

    public function delete(Taxonomy $taxonomy): void
    {
        Files::delete($this->directory().'/'.Files::safeHandle($taxonomy->handle()).'.yaml');
        $this->taxonomies = null;
    }

    private function directory(): string
    {
        return $this->contentPath.'/taxonomies';
    }
}
