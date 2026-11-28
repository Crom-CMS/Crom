<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\CpAssets;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the prebuilt CP CSS/JS from the package when they have not been published.
 */
class DistController
{
    public function __invoke(string $file): BinaryFileResponse
    {
        abort_unless(isset(CpAssets::FILES[$file]) && is_file(CpAssets::path($file)), 404);

        return response()->file(CpAssets::path($file), [
            'Content-Type' => CpAssets::FILES[$file].'; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
