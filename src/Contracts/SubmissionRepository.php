<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Forms\Submission;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Storage for form submissions, newest first.
 */
interface SubmissionRepository
{
    /**
     * @return Collection<int, Submission>
     */
    public function all(string $form): Collection;

    /**
     * @return LengthAwarePaginator<int, Submission>
     */
    public function paginate(string $form, int $perPage, int $page = 1): LengthAwarePaginator;

    public function count(string $form): int;

    public function find(string $form, string $id): ?Submission;

    public function save(Submission $submission): Submission;

    public function delete(Submission $submission): void;

    public function deleteForm(string $form): void;
}
