<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Contracts\SubmissionRepository;
use Crom\Forms\Submission;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Submissions stored in the crom_form_submissions table.
 */
class DatabaseSubmissionRepository implements SubmissionRepository
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    public function all(string $form): Collection
    {
        return $this->query($form)->get()->map(fn (object $row) => $this->hydrate($row));
    }

    public function paginate(string $form, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $total = $this->count($form);
        $items = $this->query($form)->forPage($page, $perPage)->get()->map(fn (object $row) => $this->hydrate($row));

        return new LengthAwarePaginator($items, $total, $perPage, $page);
    }

    public function count(string $form): int
    {
        return $this->table()->where('form', $form)->count();
    }

    public function find(string $form, string $id): ?Submission
    {
        $row = $this->table()->where('form', $form)->where('id', $id)->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function save(Submission $submission): Submission
    {
        $this->table()->updateOrInsert(['id' => $submission->id()], [
            'form' => $submission->formHandle(),
            'data' => json_encode($submission->data()),
            'created_at' => $submission->date()->format('Y-m-d H:i:s'),
        ]);

        return $submission;
    }

    public function delete(Submission $submission): void
    {
        $this->table()->where('id', $submission->id())->delete();
    }

    public function deleteForm(string $form): void
    {
        $this->table()->where('form', $form)->delete();
    }

    private function query(string $form): Builder
    {
        return $this->table()->where('form', $form)->orderByDesc('id');
    }

    private function hydrate(object $row): Submission
    {
        return new Submission($row->id, $row->form, (array) json_decode((string) $row->data, true), Carbon::parse($row->created_at));
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_form_submissions');
    }
}
