<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fills nocache placeholders for file-strategy pages (called by the bundled script).
 */
final class NocacheController
{
    public function __invoke(Request $request, NocacheManager $nocache): JsonResponse
    {
        $ids = $request->input('regions', []);
        if (! is_array($ids)) {
            $ids = [];
        }

        return response()->json([
            'regions' => $nocache->renderMany(array_values(array_map('strval', $ids))),
        ]);
    }
}
