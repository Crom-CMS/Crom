<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Crom\Support\Files;
use Illuminate\Http\Request;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * HTML files under public/static/{host}/{path}_{query-hash}.html.
 */
final class FileCacher implements Cacher
{
    public function __construct(private readonly UrlToolkit $urls) {}

    public function get(Request $request): ?CachedPage
    {
        $url = $this->urls->cacheUrl($request);
        if ($url === null) {
            return null;
        }

        $path = $this->absolutePath($url);
        if (! is_file($path)) {
            return null;
        }

        $html = file_get_contents($path);
        if ($html === false) {
            return null;
        }

        $meta = $this->index()[$url] ?? [];

        return new CachedPage($html, array_values(array_map('strval', (array) ($meta['regions'] ?? []))));
    }

    public function put(Request $request, string $html, array $regionIds = []): void
    {
        $url = $this->urls->cacheUrl($request);
        if ($url === null) {
            return;
        }

        $path = $this->absolutePath($url);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        Files::atomicWrite($path, $html);

        $index = $this->index();
        $index[$url] = ['regions' => array_values($regionIds), 'file' => $this->urls->fileRelativePath($url)];
        $this->writeIndex($index);
    }

    public function forget(string $url): void
    {
        $index = $this->index();
        $removed = false;

        foreach (array_keys($index) as $cached) {
            if ($cached === $url || $this->urls->pathFromUrl($cached) === $url || $this->normalize($cached) === $this->normalize($url)) {
                $this->deleteFile($cached, $index[$cached]['file'] ?? null);
                unset($index[$cached]);
                $removed = true;
            }
        }

        // Path without host: drop every host variant.
        if (str_starts_with($url, '/')) {
            foreach (array_keys($index) as $cached) {
                $path = explode('?', $this->urls->pathFromUrl($cached), 2)[0];
                if ($path === $url) {
                    $this->deleteFile($cached, $index[$cached]['file'] ?? null);
                    unset($index[$cached]);
                    $removed = true;
                }
            }
        }

        if ($removed) {
            $this->writeIndex($index);
        }
    }

    public function forgetMatching(string $pattern): void
    {
        $patternPath = explode('?', $this->urls->pathFromUrl($pattern), 2)[0];
        $index = $this->index();
        $changed = false;

        foreach (array_keys($index) as $cached) {
            $pathOnly = explode('?', $this->urls->pathFromUrl($cached), 2)[0];
            if ($this->urls->matches($patternPath, $pathOnly)) {
                $this->deleteFile($cached, $index[$cached]['file'] ?? null);
                unset($index[$cached]);
                $changed = true;
            }
        }

        if ($changed) {
            $this->writeIndex($index);
        }
    }

    public function flush(): void
    {
        $root = $this->root();
        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
        }

        $this->writeIndex([]);
    }

    public function count(): int
    {
        return count($this->index());
    }

    public function pathForUrl(string $url): ?string
    {
        foreach ($this->candidateUrls($url) as $candidate) {
            return $this->absolutePath($candidate);
        }

        // Fall back to building a path for a host-less URL.
        if (str_starts_with($url, '/')) {
            $host = strtolower((string) (parse_url((string) (config('crom.site.url') ?: config('app.url') ?: 'http://localhost'), PHP_URL_HOST) ?: 'localhost'));

            return $this->absolutePath($host.$url);
        }

        return $this->absolutePath($url);
    }

    private function root(): string
    {
        return rtrim((string) config('crom.static_caching.path', public_path('static')), '/');
    }

    private function absolutePath(string $cacheUrl): string
    {
        return $this->root().'/'.$this->urls->fileRelativePath($cacheUrl);
    }

    private function indexPath(): string
    {
        return $this->root().'/.index.json';
    }

    /**
     * @return array<string, array{regions?: list<string>, file?: string}>
     */
    private function index(): array
    {
        $path = $this->indexPath();
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, array{regions?: list<string>, file?: string}>  $index
     */
    private function writeIndex(array $index): void
    {
        $root = $this->root();
        if (! is_dir($root)) {
            mkdir($root, 0755, true);
        }

        Files::atomicWrite($this->indexPath(), json_encode($index, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    }

    private function deleteFile(string $cacheUrl, ?string $relative): void
    {
        $path = $relative ? $this->root().'/'.$relative : $this->absolutePath($cacheUrl);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function normalize(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            $parts = parse_url($url);
            $host = strtolower((string) ($parts['host'] ?? 'localhost'));
            if (! empty($parts['port'])) {
                $host .= ':'.$parts['port'];
            }
            $path = (string) ($parts['path'] ?? '/');

            return $host.($path === '' ? '/' : $path).(isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '');
        }

        return $url;
    }

    /**
     * @return list<string>
     */
    private function candidateUrls(string $url): array
    {
        $normalized = $this->normalize($url);
        if (preg_match('#^[^/]+/#', $normalized) || preg_match('#^[^/]+$#', $normalized)) {
            return [$normalized];
        }

        $host = strtolower((string) (parse_url((string) (config('crom.site.url') ?: config('app.url') ?: 'http://localhost'), PHP_URL_HOST) ?: 'localhost'));

        return [$host.($url === '' ? '/' : $url)];
    }
}
