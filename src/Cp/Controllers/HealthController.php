<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Doctor\Doctor;
use Illuminate\Contracts\View\View;

class HealthController
{
    use AuthorizesPermission;

    public function __invoke(Doctor $doctor): View
    {
        $this->authorize('health.view');

        return view('crom::cp.health.index', [
            'report' => $doctor->report(),
        ]);
    }
}
