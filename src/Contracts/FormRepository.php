<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Forms\Form;
use Illuminate\Support\Collection;

/**
 * Storage for form definitions.
 */
interface FormRepository
{
    /**
     * @return Collection<string, Form>
     */
    public function all(): Collection;

    public function find(string $handle): ?Form;

    public function save(Form $form): Form;

    public function delete(Form $form): void;
}
