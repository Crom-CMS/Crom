<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Contracts\AssetRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssetsController
{
    use RespondsWithApi;

    public function __construct(private readonly AssetRepository $assets) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, 'assets', function () use ($request) {
            $folder = (string) $request->query('folder', '');
            $data = $this->assets->in($folder)
                ->map(fn ($asset) => $this->serializer()->asset($asset))
                ->values()
                ->all();

            return $this->json($this->serializer()->wrap($data, null, [
                'folder' => $folder,
                'folders' => $this->assets->folders($folder),
            ]));
        });
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->cached($request, 'assets', function () use ($id) {
            $path = rawurldecode($id);
            $asset = $this->assets->find($path) ?? abort(404);

            return $this->json($this->serializer()->wrap($this->serializer()->asset($asset)));
        });
    }
}
