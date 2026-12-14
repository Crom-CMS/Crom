<?php

declare(strict_types=1);

namespace Crom\Cp\Support;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Contracts\EntryRepository;

/**
 * Builds and saves the page tree of a structured collection.
 */
class EntryTree
{
    public function __construct(private readonly EntryRepository $entries) {}

    /**
     * @return array<int, array{entry: Entry, children: array}>
     */
    public function build(Collection $collection): array
    {
        $all = $this->entries->query()->whereCollection($collection->handle())->orderBy('order')->get();
        $byParent = [];
        $ids = $all->map->id()->flip();

        foreach ($all as $entry) {
            $parent = $entry->parent() && isset($ids[$entry->parent()]) ? $entry->parent() : '';
            $byParent[$parent][] = $entry;
        }

        $branch = function (string $parent, int $depth) use (&$branch, $byParent): array {
            return array_map(fn (Entry $entry) => [
                'entry' => $entry,
                'children' => $depth < 50 ? $branch((string) $entry->id(), $depth + 1) : [],
            ], $byParent[$parent] ?? []);
        };

        return $branch('', 0);
    }

    /**
     * Apply a submitted tree ([{id, children: [...]}, ...]); only changed entries are saved.
     *
     * @return int number of entries saved
     */
    public function save(Collection $collection, array $tree): int
    {
        $saved = 0;

        $walk = function (array $nodes, ?string $parent, int $depth) use (&$walk, &$saved, $collection): void {
            foreach (array_values($nodes) as $index => $node) {
                $id = is_array($node) ? ($node['id'] ?? null) : null;
                $entry = is_string($id) ? $this->entries->find($id) : null;

                if (! $entry || $entry->collectionHandle() !== $collection->handle() || $depth > 50) {
                    continue;
                }

                $nextParent = $collection->homeEntryId($entry->site()) === $entry->id() ? null : $parent;

                if ($entry->parent() !== $nextParent || $entry->order() !== $index + 1) {
                    $entry->setParent($nextParent)->setOrder($index + 1);
                    $this->entries->save($entry);
                    $saved++;
                }

                $walk((array) ($node['children'] ?? []), $entry->id(), $depth + 1);
            }
        };

        $walk($tree, null, 0);

        return $saved;
    }
}
