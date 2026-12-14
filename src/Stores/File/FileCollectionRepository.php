<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Collection as ContentCollection;
use Crom\Contracts\CollectionRepository;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Collection definitions stored as content/collections/{handle}.yaml.
 */
class FileCollectionRepository implements CollectionRepository
{
    /** @var Collection<string, ContentCollection>|null */
    private ?Collection $collections = null;

    public function __construct(private readonly string $contentPath) {}

    public function all(): Collection
    {
        return $this->collections ??= (new Collection(glob($this->directory().'/*.yaml') ?: []))
            ->mapWithKeys(fn (string $file) => [
                basename($file, '.yaml') => ContentCollection::make(basename($file, '.yaml'), Yaml::parseFile($file)),
            ])
            ->sortBy(fn (ContentCollection $c) => $c->title());
    }

    public function find(string $handle): ?ContentCollection
    {
        return $this->all()->get($handle);
    }

    /**
     * Forget the definitions loaded during this request.
     */
    public function flush(): void
    {
        $this->collections = null;
    }

    public function save(ContentCollection $collection): ContentCollection
    {
        $path = $this->directory().'/'.Files::safeHandle($collection->handle()).'.yaml';
        Files::atomicWrite($path, Yaml::dump($collection->config()));

        if (! is_dir($this->directory().'/'.$collection->handle())) {
            mkdir($this->directory().'/'.$collection->handle(), 0755, true);
        }

        $this->collections = null;

        return $collection;
    }

    public function delete(ContentCollection $collection): void
    {
        $handle = Files::safeHandle($collection->handle());
        Files::delete($this->directory().'/'.$handle.'.yaml');

        $entries = $this->directory().'/'.$handle;

        if (is_dir($entries)) {
            File::deleteDirectory($entries);
        }

        $this->collections = null;
    }

    private function directory(): string
    {
        return $this->contentPath.'/collections';
    }
}
