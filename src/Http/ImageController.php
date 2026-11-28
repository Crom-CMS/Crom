<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Imaging\ImageGenerator;
use Crom\Support\InvalidPathException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves on-the-fly image transforms from `/!/crom/img/{params}/{path}`.
 */
class ImageController
{
    public function __invoke(string $params, string $path, ImageGenerator $images): Response
    {
        try {
            return $images->response($params, $path);
        } catch (InvalidPathException) {
            abort(404);
        }
    }
}
