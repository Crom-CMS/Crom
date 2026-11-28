<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Cp\Livewire\Concerns\AuthorizesCp;
use Livewire\Component;

/**
 * Base for CP Livewire components. Every request (including updates) must come from a CP super admin.
 */
abstract class CpComponent extends Component
{
    use AuthorizesCp;

    protected function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('crom-toast', message: $message, type: $type);
    }
}
