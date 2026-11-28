<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobStore;
use Illuminate\Http\JsonResponse;

class JobsController
{
    use AuthorizesPermission;

    public function show(string $job, JobStore $store): JsonResponse
    {
        $this->authorizeTools();
        $state = $store->find($job);
        abort_unless($state, 404);

        return response()->json($state->toArray());
    }

    public function continue(string $job, JobRunner $runner): JsonResponse
    {
        $this->authorizeTools();
        $state = $runner->continue($job);

        return response()->json($state->toArray());
    }

    private function authorizeTools(): void
    {
        $user = auth('crom')->user();
        abort_unless($user && (
            $user->can('utilities')
            || $user->can('import')
            || $user->can('backups')
            || $user->can('health.view')
        ), 403);
    }
}
