<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;

/**
 * Bundled GraphiQL explorer (CP auth). Only registered when GraphQL is enabled.
 */
class GraphiqlController
{
    use AuthorizesPermission;

    public function __invoke(): View
    {
        abort_unless(config('crom.graphql.enabled'), 404);
        $this->authorize('utilities');

        return view('crom::cp.graphiql', [
            'endpoint' => url(trim((string) config('crom.graphql.route', 'graphql'), '/')),
        ]);
    }
}
