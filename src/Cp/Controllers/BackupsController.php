<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Backup\BackupManager;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Support\SafeZip;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupsController
{
    use AuthorizesPermission;

    public function index(BackupManager $backups): View
    {
        $this->authorize('backups');

        return view('crom::cp.backups.index', [
            'backups' => $backups->list(),
            'config' => [
                'path' => $backups->directory(),
                'retention' => (int) config('crom.backups.retention', 7),
                'schedule' => (string) config('crom.backups.schedule', 'daily'),
                'include_assets' => (bool) config('crom.backups.include_assets', true),
            ],
            'zipAvailable' => SafeZip::available(),
            'zipMessage' => SafeZip::missingMessage(),
        ]);
    }

    public function store(BackupManager $backups): RedirectResponse
    {
        $this->authorize('backups');
        try {
            $path = $backups->create();
        } catch (\Throwable $e) {
            return back()->withErrors(['backup' => $e->getMessage()]);
        }

        return back()->with('crom.status', __('Backup created: :name', ['name' => basename($path)]));
    }

    public function download(string $backup, BackupManager $backups): StreamedResponse
    {
        $this->authorize('backups');
        $path = $backups->path($backup);
        abort_unless(is_file($path), 404);

        return response()->streamDownload(function () use ($path) {
            $stream = fopen($path, 'rb');
            if ($stream) {
                fpassthru($stream);
                fclose($stream);
            }
        }, basename($path), ['Content-Type' => 'application/zip']);
    }

    public function destroy(string $backup, BackupManager $backups): RedirectResponse
    {
        $this->authorize('backups');
        $backups->delete($backup);

        return back()->with('crom.status', __('Backup deleted.'));
    }

    public function restore(Request $request, string $backup, BackupManager $backups): RedirectResponse
    {
        $this->authorize('backups');
        $request->validate(['confirm' => ['required', 'in:RESTORE']]);
        try {
            $backups->restore($backup, true);
        } catch (\Throwable $e) {
            return back()->withErrors(['restore' => $e->getMessage()]);
        }

        return back()->with('crom.status', __('Backup restored. A pre-restore safety backup was created.'));
    }
}
