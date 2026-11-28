<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

/**
 * Idempotent Apache/LiteSpeed rewrite block between CROM STATIC markers,
 * plus the Nginx equivalent as text.
 *
 * Serves static files only for GET requests with an empty query string, and
 * never when a CP bypass / remember cookie is present. Query variants
 * (page, q, …) are served by Laravel from the file cacher.
 */
final class HtaccessInstaller
{
    public const START = '# CROM STATIC START';

    public const END = '# CROM STATIC END';

    public function apacheBlock(): string
    {
        $bypass = StaticCache::BYPASS_COOKIE;

        $block = <<<'APACHE'
# CROM STATIC START
<IfModule mod_rewrite.c>
    RewriteEngine On
    # File static cache: GET only, no query string, never for CP users.
    RewriteCond %{REQUEST_METHOD} GET
    RewriteCond %{QUERY_STRING} ^$
    RewriteCond %{HTTP_COOKIE} !__BYPASS__=1
    RewriteCond %{HTTP_COOKIE} !remember_crom_
    RewriteCond %{DOCUMENT_ROOT}/static/%{HTTP_HOST}/_.html -f
    RewriteRule ^$ static/%{HTTP_HOST}/_.html [L]
    RewriteCond %{REQUEST_METHOD} GET
    RewriteCond %{QUERY_STRING} ^$
    RewriteCond %{HTTP_COOKIE} !__BYPASS__=1
    RewriteCond %{HTTP_COOKIE} !remember_crom_
    RewriteCond %{DOCUMENT_ROOT}/static/%{HTTP_HOST}/$1_.html -f
    RewriteRule ^(.+)/?$ static/%{HTTP_HOST}/$1_.html [L]
</IfModule>
# CROM STATIC END
APACHE;

        return str_replace('__BYPASS__', $bypass, $block);
    }

    public function nginxBlock(): string
    {
        $bypass = StaticCache::BYPASS_COOKIE;

        $block = <<<'NGINX'
# Crom static cache (file strategy) — place inside the server { } block.
# Only GET with an empty query string; skip when CP bypass / remember cookies are set.
map $http_cookie $crom_static_ok {
    default 1;
    "~*__BYPASS__=1" 0;
    "~*remember_crom_" 0;
}
location / {
    error_page 418 = @crom_static;
    if ($request_method = GET) {
        return 418;
    }
    try_files $uri $uri/ /index.php?$query_string;
}
location @crom_static {
    if ($query_string != "") {
        rewrite ^ /index.php last;
    }
    if ($crom_static_ok = 0) {
        rewrite ^ /index.php last;
    }
    try_files /static/$host${uri}_.html /static/$host/_.html /index.php?$query_string;
}
NGINX;

        return str_replace('__BYPASS__', $bypass, $block);
    }

    /**
     * Insert or replace the marked block in public/.htaccess.
     *
     * @return array{path: string, action: string, nginx: string}
     */
    public function install(?string $htaccessPath = null): array
    {
        $path = $htaccessPath ?? public_path('.htaccess');
        $block = trim($this->apacheBlock())."\n";

        if (! is_file($path)) {
            $dir = dirname($path);
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($path, $block."\n");

            return ['path' => $path, 'action' => 'created', 'nginx' => $this->nginxBlock()];
        }

        $contents = (string) file_get_contents($path);

        if (str_contains($contents, self::START) && str_contains($contents, self::END)) {
            $updated = preg_replace(
                '/'.preg_quote(self::START, '/').'.*?'.preg_quote(self::END, '/').'/s',
                trim($block),
                $contents,
                1,
            );
            file_put_contents($path, $updated);

            return ['path' => $path, 'action' => 'updated', 'nginx' => $this->nginxBlock()];
        }

        // Insert after "RewriteEngine On" when present, otherwise prepend.
        if (preg_match('/^(\s*RewriteEngine\s+On\s*)$/mi', $contents, $m, PREG_OFFSET_CAPTURE)) {
            $offset = $m[0][1] + strlen($m[0][0]);
            $contents = substr($contents, 0, $offset)."\n\n".$block.substr($contents, $offset);
        } else {
            $contents = $block."\n".$contents;
        }

        file_put_contents($path, $contents);

        return ['path' => $path, 'action' => 'inserted', 'nginx' => $this->nginxBlock()];
    }
}
