<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Contracts\SubmissionRepository;
use Crom\Forms\Submission;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Submissions stored as {path}/{form}/{id}.yaml, outside the content folder
 * since they are visitor data rather than site content.
 */
class FileSubmissionRepository implements SubmissionRepository
{
    public function __construct(private readonly string $path) {}

    public function all(string $form): Collection
    {
        return $this->files($form)->map(fn (string $file) => $this->load($form, $file))->filter()->values();
    }

    public function paginate(string $form, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $files = $this->files($form);
        $items = $files->forPage($page, $perPage)->map(fn (string $file) => $this->load($form, $file))->filter()->values();

        return new LengthAwarePaginator($items, $files->count(), $perPage, $page);
    }

    public function count(string $form): int
    {
        return $this->files($form)->count();
    }

    public function find(string $form, string $id): ?Submission
    {
        if (! preg_match('/^[a-z0-9]{26}$/', $id)) {
            return null;
        }

        $file = $this->directory($form).'/'.$id.'.yaml';

        return is_file($file) ? $this->load($form, $file) : null;
    }

    public function save(Submission $submission): Submission
    {
        Files::atomicWrite($this->directory($submission->formHandle()).'/'.$submission->id().'.yaml', Yaml::dump([
            'date' => $submission->date()->format('Y-m-d H:i:s'),
            'data' => $submission->data(),
        ]));

        return $submission;
    }

    public function delete(Submission $submission): void
    {
        Files::delete($this->directory($submission->formHandle()).'/'.$submission->id().'.yaml');
    }

    public function deleteForm(string $form): void
    {
        File::deleteDirectory($this->directory($form));
    }

    /**
     * Submission files, newest first.
     *
     * @return Collection<int, string>
     */
    private function files(string $form): Collection
    {
        return (new Collection(glob($this->directory($form).'/*.yaml') ?: []))->sortDesc()->values();
    }

    private function load(string $form, string $file): ?Submission
    {
        $contents = Yaml::parseFile($file);

        return new Submission(
            basename($file, '.yaml'),
            $form,
            (array) ($contents['data'] ?? []),
            Carbon::parse((string) ($contents['date'] ?? '@'.filemtime($file))),
        );
    }

    private function directory(string $form): string
    {
        return rtrim($this->path, '/').'/'.Files::safeHandle($form);
    }
}
