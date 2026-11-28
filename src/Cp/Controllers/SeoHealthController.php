<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;

/**
 * CP Tools → SEO health dashboard.
 */
class SeoHealthController
{
    use AuthorizesPermission;

    public function __invoke(): View
    {
        $this->authorize('seo.health.view');

        return view('crom::cp.seo-health', [
            'title' => __('SEO health'),
        ]);
    }
}
