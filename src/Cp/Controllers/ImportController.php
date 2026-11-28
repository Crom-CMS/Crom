<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Import\Csv\CsvImporter;
use Crom\Import\WordPress\WordPressImportJob;
use Crom\Import\WordPress\WxRReader;
use Crom\Import\Zip\ContentExporter;
use Crom\Import\Zip\ContentImporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobStore;
use Crom\Support\SafeZip;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController
{
    use AuthorizesPermission;

    public function index(): View
    {
        $this->authorize('import');

        return view('crom::cp.import.index', [
            'zipAvailable' => SafeZip::available(),
            'zipMessage' => SafeZip::missingMessage(),
        ]);
    }

    public function wordpress(): View
    {
        $this->authorize('import');

        return view('crom::cp.import.wordpress.wizard', [
            'collections' => \Crom\Facades\Crom::collections(),
        ]);
    }

    public function wordpressDryRun(Request $request, WxRReader $reader): JsonResponse
    {
        $this->authorize('import');
        $data = $request->validate([
            'wxr' => ['required', 'file', 'mimes:xml,txt', 'max:102400'],
        ]);
        $path = $data['wxr']->storeAs('crom-imports', 'wxr-'.uniqid().'.xml', 'local');
        $full = storage_path('app/'.$path);
        $summary = $reader->summarize($full);

        return response()->json(['path' => $full, 'summary' => $summary]);
    }

    public function wordpressStart(Request $request, JobRunner $jobs): JsonResponse
    {
        $this->authorize('import');
        $data = $request->validate([
            'wxr_path' => ['required', 'string'],
            'posts_collection' => ['required', 'string', 'max:64'],
            'pages_collection' => ['required', 'string', 'max:64'],
            'content_format' => ['required', 'in:rich_text,markdown'],
            'uploads_path' => ['nullable', 'string', 'max:500'],
            'download_images' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        abort_unless(is_file($data['wxr_path']), 422, 'WXR file missing.');

        $state = $jobs->start(WordPressImportJob::TYPE, [
            'wxr' => $data['wxr_path'],
            'posts_collection' => $data['posts_collection'],
            'pages_collection' => $data['pages_collection'],
            'content_format' => $data['content_format'],
            'uploads_path' => (string) ($data['uploads_path'] ?? ''),
            'download_images' => (bool) ($data['download_images'] ?? false),
            'dry_run' => (bool) ($data['dry_run'] ?? false),
        ]);

        return response()->json($state->toArray());
    }

    public function csv(): View
    {
        $this->authorize('import');

        return view('crom::cp.import.csv.wizard', [
            'collections' => \Crom\Facades\Crom::collections(),
            'resources' => app(\Crom\Resources\ResourceManager::class)->all(),
        ]);
    }

    public function csvPreview(Request $request, JobRunner $jobs): JsonResponse
    {
        $this->authorize('import');
        $data = $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt', 'max:51200'],
            'delimiter' => ['nullable', 'string', 'max:1'],
            'target' => ['required', 'in:collection,resource'],
            'handle' => ['required', 'string', 'max:64'],
        ]);
        $path = $data['csv']->storeAs('crom-imports', 'csv-'.uniqid().'.csv', 'local');
        $full = storage_path('app/'.$path);
        $state = $jobs->start(CsvImporter::TYPE, [
            'path' => $full,
            'delimiter' => $data['delimiter'] ?? ',',
            'target' => $data['target'],
            'handle' => $data['handle'],
            'dry_run' => true,
            'mapping' => [],
        ]);

        return response()->json($state->toArray());
    }

    public function csvStart(Request $request, JobRunner $jobs): JsonResponse
    {
        $this->authorize('import');
        $data = $request->validate([
            'path' => ['required', 'string'],
            'delimiter' => ['nullable', 'string', 'max:1'],
            'target' => ['required', 'in:collection,resource'],
            'handle' => ['required', 'string', 'max:64'],
            'mode' => ['required', 'in:create,update,upsert'],
            'match_on' => ['required', 'string', 'max:64'],
            'mapping' => ['nullable', 'array'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);
        abort_unless(is_file($data['path']), 422);

        $state = $jobs->start(CsvImporter::TYPE, [
            'path' => $data['path'],
            'delimiter' => $data['delimiter'] ?? ',',
            'target' => $data['target'],
            'handle' => $data['handle'],
            'mode' => $data['mode'],
            'match_on' => $data['match_on'],
            'mapping' => $data['mapping'] ?? [],
            'dry_run' => (bool) ($data['dry_run'] ?? false),
        ]);

        return response()->json($state->toArray());
    }

    public function exportStart(JobRunner $jobs): JsonResponse
    {
        $this->authorize('import');
        if (! SafeZip::available()) {
            return response()->json(['error' => SafeZip::missingMessage()], 422);
        }
        $state = $jobs->start(ContentExporter::TYPE, []);

        return response()->json($state->toArray());
    }

    public function exportDownload(string $job, JobStore $store): StreamedResponse|RedirectResponse
    {
        $this->authorize('import');
        $state = $store->find($job);
        abort_unless($state && ! empty($state->summary['zip']) && is_file($state->summary['zip']), 404);
        $path = (string) $state->summary['zip'];

        return response()->streamDownload(function () use ($path) {
            $stream = fopen($path, 'rb');
            if ($stream) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 'crom-export-'.now()->format('Y-m-d-His').'.zip', ['Content-Type' => 'application/zip']);
    }

    public function zipImportStart(Request $request, JobRunner $jobs): JsonResponse
    {
        $this->authorize('import');
        if (! SafeZip::available()) {
            return response()->json(['error' => SafeZip::missingMessage()], 422);
        }
        $data = $request->validate([
            'zip' => ['required', 'file', 'mimes:zip', 'max:512000'],
        ]);
        $path = $data['zip']->storeAs('crom-imports', 'zip-'.uniqid().'.zip', 'local');
        $full = storage_path('app/'.$path);
        $state = $jobs->start(ContentImporter::TYPE, ['zip' => $full]);

        return response()->json($state->toArray());
    }
}
