<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Content\Entry;
use Crom\Contracts\RevisionRepository;
use Crom\Revisions\Revision;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Revisions under storage/crom/revisions/{collection}/{site}/{entry-id}/.
 */
class FileRevisionRepository implements RevisionRepository
{
    public function __construct(private readonly string $path) {}

    public function forEntry(Entry $entry): Collection
    {
        $dir = $this->directory($entry);

        if (! is_dir($dir)) {
            return collect();
        }

        return collect(glob($dir.'/*.yaml') ?: [])
            ->filter(fn (string $file) => basename($file) !== 'working.yaml')
            ->map(fn (string $file) => $this->load($file))
            ->filter()
            ->sort(fn (Revision $a, Revision $b) => $b->date() <=> $a->date() ?: strcmp($b->id(), $a->id()))
            ->values();
    }

    public function find(string $id): ?Revision
    {
        if (! preg_match('/^[A-Za-z0-9]{26}$/', $id)) {
            return null;
        }

        $matches = glob($this->path.'/*/*/*/'.$id.'.yaml') ?: [];

        return $matches === [] ? null : $this->load($matches[0]);
    }

    public function workingCopy(Entry $entry): ?Revision
    {
        $file = $this->directory($entry).'/working.yaml';

        return is_file($file) ? $this->load($file) : null;
    }

    public function save(Revision $revision): Revision
    {
        $entry = Entry::make($revision->collection())->setId($revision->entryId())->setSite($revision->site());
        $dir = $this->directory($entry);
        $name = $revision->working() ? 'working.yaml' : $revision->id().'.yaml';

        Files::atomicWrite($dir.'/'.$name, Yaml::dump([
            'id' => $revision->id(),
            'entry_id' => $revision->entryId(),
            'collection' => $revision->collection(),
            'site' => $revision->site(),
            'user' => $revision->userId(),
            'action' => $revision->action(),
            'message' => $revision->message(),
            'date' => $revision->date()->format('Y-m-d H:i:s'),
            'working' => $revision->working(),
            'snapshot' => $revision->snapshot(),
        ]));

        return $revision;
    }

    public function delete(Revision $revision): void
    {
        $entry = Entry::make($revision->collection())->setId($revision->entryId())->setSite($revision->site());
        $name = $revision->working() ? 'working.yaml' : $revision->id().'.yaml';
        Files::delete($this->directory($entry).'/'.$name);
    }

    public function deleteWorkingCopy(Entry $entry): void
    {
        Files::delete($this->directory($entry).'/working.yaml');
    }

    public function deleteForEntry(Entry $entry): void
    {
        File::deleteDirectory($this->directory($entry));
    }

    public function prune(Entry $entry, int $keep): int
    {
        $revisions = $this->forEntry($entry);

        if ($revisions->count() <= $keep) {
            return 0;
        }

        $deleted = 0;

        foreach ($revisions->slice($keep) as $revision) {
            $this->delete($revision);
            $deleted++;
        }

        return $deleted;
    }

    private function load(string $file): ?Revision
    {
        $data = Yaml::parseFile($file);

        if (empty($data['id']) || empty($data['entry_id'])) {
            return null;
        }

        return new Revision(
            (string) $data['id'],
            (string) $data['entry_id'],
            (string) ($data['collection'] ?? ''),
            (string) ($data['site'] ?? 'default'),
            (string) ($data['action'] ?? Revision::ACTION_SAVE),
            Carbon::parse((string) ($data['date'] ?? '@'.filemtime($file))),
            (array) ($data['snapshot'] ?? []),
            isset($data['user']) ? (string) $data['user'] : null,
            isset($data['message']) ? (string) $data['message'] : null,
            (bool) ($data['working'] ?? basename($file) === 'working.yaml'),
        );
    }

    private function directory(Entry $entry): string
    {
        return rtrim($this->path, '/')
            .'/'.Files::safeHandle($entry->collectionHandle())
            .'/'.Files::safeHandle($entry->site())
            .'/'.Files::safeHandle((string) $entry->id());
    }
}
