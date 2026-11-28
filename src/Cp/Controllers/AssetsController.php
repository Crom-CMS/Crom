<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Support\Files;
use Crom\Support\InvalidPathException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Asset library page and the JSON endpoints used by it and by the asset picker.
 */
class AssetsController
{
    use AuthorizesPermission;

    public function __construct(private readonly AssetRepository $assets) {}

    public function index(): View
    {
        $this->authorize('assets');

        return view('crom::cp.assets.index');
    }

    public function browse(Request $request): JsonResponse
    {
        $this->authorize('assets');
        $folder = $this->folder($request->query('folder'));
        $parent = $folder === '' ? null : (dirname($folder) === '.' ? '' : dirname($folder));

        return response()->json([
            'folder' => $folder,
            'parent' => $parent,
            'folders' => array_map(fn (string $path) => ['path' => $path, 'name' => basename($path)], $this->assets->folders($folder)),
            'assets' => $this->assets->in($folder)->map(fn (Asset $asset) => $asset->toArray())->values(),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->authorize('assets');
        $extensions = implode(',', (array) config('crom.assets.allowed_extensions', []));

        $request->validate([
            'folder' => ['nullable', 'string'],
            'files' => ['required', 'array', 'max:50'],
            'files.*' => ['file', 'max:'.(int) config('crom.assets.max_size', 20480), 'extensions:'.$extensions],
        ]);

        $folder = $this->folder($request->input('folder'));
        $uploaded = [];

        foreach ($request->file('files') as $file) {
            try {
                $uploaded[] = $this->assets->upload($file, $folder)->toArray();
            } catch (InvalidPathException $e) {
                throw ValidationException::withMessages(['files' => $e->getMessage()]);
            }
        }

        return response()->json(['assets' => $uploaded]);
    }

    public function updateMeta(Request $request): JsonResponse
    {
        $this->authorize('assets');
        $data = $request->validate([
            'path' => ['required', 'string'],
            'alt' => ['nullable', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:255'],
            'focus_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'focus_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $asset = $this->assets->find($data['path']) ?? abort(404);
        $asset->set('alt', $data['alt'] ?? null)->set('title', $data['title'] ?? null);

        if (array_key_exists('focus_x', $data) || array_key_exists('focus_y', $data)) {
            $asset->set('focus_x', isset($data['focus_x']) ? round((float) $data['focus_x'], 2) : null);
            $asset->set('focus_y', isset($data['focus_y']) ? round((float) $data['focus_y'], 2) : null);
        }

        return response()->json(['asset' => $this->assets->save($asset)->toArray()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->authorize('assets');
        $asset = $this->assets->find((string) $request->input('path')) ?? abort(404);
        $this->assets->delete($asset);

        return response()->json(['deleted' => true]);
    }

    public function createFolder(Request $request): JsonResponse
    {
        $this->authorize('assets');
        $data = $request->validate(['parent' => ['nullable', 'string'], 'name' => ['required', 'string', 'max:100']]);

        try {
            $path = $this->assets->createFolder(ltrim($this->folder($data['parent'] ?? '').'/'.$data['name'], '/'));
        } catch (InvalidPathException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return response()->json(['path' => $path]);
    }

    public function deleteFolder(Request $request): JsonResponse
    {
        $this->authorize('assets');
        try {
            $this->assets->deleteFolder($this->folder($request->input('path')));
        } catch (InvalidPathException $e) {
            throw ValidationException::withMessages(['path' => $e->getMessage()]);
        }

        return response()->json(['deleted' => true]);
    }

    private function folder(mixed $folder): string
    {
        try {
            return Files::safeRelative(is_string($folder) ? $folder : '');
        } catch (InvalidPathException $e) {
            throw ValidationException::withMessages(['folder' => $e->getMessage()]);
        }
    }
}
