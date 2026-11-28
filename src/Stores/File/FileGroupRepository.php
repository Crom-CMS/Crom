<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Group;
use Crom\Contracts\GroupRepository;
use Crom\Support\Files;
use Crom\Support\InvalidPathException;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Groups stored as content/groups/{handle}.yaml.
 */
class FileGroupRepository implements GroupRepository
{
    public function __construct(private readonly string $contentPath) {}

    public function all(): Collection
    {
        $groups = new Collection;

        foreach (glob($this->contentPath.'/groups/*.yaml') ?: [] as $file) {
            $handle = basename($file, '.yaml');

            if ($group = $this->find($handle)) {
                $groups->put($handle, $group);
            }
        }

        return $groups->sortBy(fn (Group $group) => strtolower($group->title()), SORT_NATURAL)->values();
    }

    public function find(string $handle): ?Group
    {
        $handle = Files::safeHandle($handle);
        $path = $this->path($handle);

        if (! is_file($path)) {
            return null;
        }

        $raw = Yaml::parseFile($path);

        return Group::make(
            $handle,
            (string) ($raw['title'] ?? ''),
            array_values((array) ($raw['permissions'] ?? [])),
        );
    }

    public function save(Group $group): Group
    {
        $handle = Files::safeHandle($group->handle());
        Files::atomicWrite($this->path($handle), Yaml::dump([
            'title' => $group->title(),
            'permissions' => $group->permissions(),
        ]));

        return $group;
    }

    public function delete(Group $group): void
    {
        Files::delete($this->path(Files::safeHandle($group->handle())));
    }

    private function path(string $handle): string
    {
        if ($handle === '' || str_contains($handle, '/') || str_contains($handle, '..')) {
            throw new InvalidPathException('Invalid group handle.');
        }

        return $this->contentPath.'/groups/'.$handle.'.yaml';
    }
}
