<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;

/**
 * CP Tools → Git.
 */
class GitController
{
    use AuthorizesPermission;

    public function __invoke(): View
    {
        $this->authorize('git.view');

        return view('crom::cp.git', [
            'title' => __('Git'),
        ]);
    }
}
