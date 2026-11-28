<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\OpenApiGenerator;
use Illuminate\Http\JsonResponse;

final class OpenApiController
{
    public function __invoke(OpenApiGenerator $generator): JsonResponse
    {
        return response()->json($generator->generate());
    }
}
