<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Contracts\EntryRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Crom;
use Crom\Forms\TestMail;
use Crom\Imaging\ImageGenerator;
use Crom\Scheduling\SchedulerHeartbeat;
use Crom\Search\SearchManager;
use Crom\StaticCaching\StaticCache;
use Crom\Templates\TemplateCache;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/**
 * Maintenance tools: rebuild the index, clear caches, inspect the install, test mail, export content.
 */
class UtilitiesController
{
    use AuthorizesPermission;

    public function index(StaticCache $staticCache): View
    {
        $this->authorize('utilities');

        return view('crom::cp.utilities.index', [
            'info' => $this->systemInfo($staticCache),
        ]);
    }

    public function rebuildIndex(EntryRepository $entries): RedirectResponse
    {
        $this->authorize('utilities');
        $count = $entries->rebuild();

        return $this->back(__('Rebuilt the Crom index (:count entries).', ['count' => $count]));
    }

    public function rebuildSearch(SearchManager $search): RedirectResponse
    {
        $this->authorize('utilities');

        if (! $search->enabled()) {
            return $this->back(__('No search indexes are configured.'));
        }

        $count = $search->rebuild();

        return $this->back(__('Rebuilt the search index (:count documents).', ['count' => $count]));
    }

    public function clearCaches(TemplateCache $templates, ImageGenerator $images): RedirectResponse
    {
        $this->authorize('utilities');
        $cleared = $templates->clear();
        $imagesCleared = $images->clearCache();
        Artisan::call('view:clear');

        return $this->back(__('Cleared :count Crom template caches, :images image transforms, and the Blade view cache.', [
            'count' => $cleared,
            'images' => $imagesCleared,
        ]));
    }

    public function clearStaticCache(StaticCache $staticCache): RedirectResponse
    {
        $this->authorize('utilities');

        if (! $staticCache->enabled()) {
            return $this->back(__('Static caching is disabled.'));
        }

        $count = $staticCache->count();
        $staticCache->flush();

        return $this->back(__('Cleared :count statically cached page(s).', ['count' => $count]));
    }

    public function warmStaticCache(StaticCache $staticCache): RedirectResponse
    {
        $this->authorize('utilities');

        if (! $staticCache->enabled()) {
            return $this->back(__('Static caching is disabled.'));
        }

        Artisan::call('crom:static:warm');

        return $this->back(__('Static cache warm finished: :output', [
            'output' => trim(Artisan::output()) ?: __('done'),
        ]));
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $this->authorize('utilities');
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            Mail::to($data['email'])->send(new TestMail);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'email' => __('Could not send the email: :error', ['error' => $e->getMessage()]),
            ]);
        }

        return $this->back(__('Test email sent to :email.', ['email' => $data['email']]));
    }

    public function exportContent(): StreamedResponse|RedirectResponse
    {
        $this->authorize('utilities');
        if (! class_exists(ZipArchive::class)) {
            return $this->back(__('The PHP zip extension is not available on this server.'));
        }

        $content = rtrim((string) config('crom.paths.content'), '/');
        $blueprints = rtrim((string) config('crom.paths.blueprints'), '/');
        $fieldsets = rtrim((string) config('crom.paths.fieldsets'), '/');

        $tmp = tempnam(sys_get_temp_dir(), 'crom-export-');

        if ($tmp === false) {
            return $this->back(__('Could not create a temporary file for the export.'));
        }

        $zipPath = $tmp.'.zip';
        @unlink($tmp);

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return $this->back(__('Could not create the zip archive.'));
        }

        $this->addDirectoryToZip($zip, $content, 'content');
        $this->addDirectoryToZip($zip, $blueprints, 'blueprints');
        $this->addDirectoryToZip($zip, $fieldsets, 'fieldsets');
        $zip->close();

        $name = 'crom-export-'.now()->format('Y-m-d-His').'.zip';

        return response()->streamDownload(function () use ($zipPath) {
            $stream = fopen($zipPath, 'rb');

            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }

            @unlink($zipPath);
        }, $name, ['Content-Type' => 'application/zip']);
    }

    /**
     * @return array<string, mixed>
     */
    private function systemInfo(StaticCache $staticCache): array
    {
        $content = (string) config('crom.paths.content');
        $storage = storage_path();
        $link = public_path('storage');

        return [
            'crom' => Crom::VERSION,
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'storage_default' => (string) config('crom.storage.default', 'file'),
            'storage_entries' => \Crom\Stores\Drivers::for('entries'),
            'storage_users' => \Crom\Stores\Drivers::for('users'),
            'storage_terms' => \Crom\Stores\Drivers::for('terms'),
            'storage_submissions' => \Crom\Stores\Drivers::for('submissions'),
            'storage_collections' => \Crom\Stores\Drivers::for('collections'),
            'storage_globals' => \Crom\Stores\Drivers::for('globals'),
            'storage_taxonomies' => \Crom\Stores\Drivers::for('taxonomies'),
            'storage_navigation' => \Crom\Stores\Drivers::for('navigation'),
            'storage_assets' => \Crom\Stores\Drivers::for('assets'),
            'site_url' => (string) (config('crom.site.url') ?: url('/')),
            'mailer' => (string) config('mail.default'),
            'content_writable' => is_dir($content) ? is_writable($content) : is_writable(dirname($content)),
            'storage_writable' => is_writable($storage),
            'storage_link' => is_link($link) || (is_dir($link) && ! is_link($link)),
            'zip_available' => class_exists(ZipArchive::class),
            'disk_free' => @disk_free_space(base_path()) ?: null,
            'scheduler_active' => SchedulerHeartbeat::isActive(),
            'scheduler_last_run' => SchedulerHeartbeat::lastRun()?->diffForHumans(),
            'static_strategy' => $staticCache->strategy() ?? __('Off'),
            'static_cached_pages' => $staticCache->enabled() ? $staticCache->count() : 0,
            'static_enabled' => $staticCache->enabled(),
        ];
    }

    private function addDirectoryToZip(ZipArchive $zip, string $path, string $prefix): void
    {
        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            $relative = $prefix.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($path))), '/');

            if ($file->isDir()) {
                $zip->addEmptyDir($relative);
            } else {
                $zip->addFile($file->getPathname(), $relative);
            }
        }
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('crom.utilities.index')->with('crom.status', $message);
    }
}
