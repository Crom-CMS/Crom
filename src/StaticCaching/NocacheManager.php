<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

use Crom\Forms\FormProtector;
use Crom\Templates\Context;
use Crom\Templates\Nodes\Node;
use Crom\Templates\Runtime;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use JsonSerializable;
use Laravel\SerializableClosure\SerializableClosure;
use Stringable;
use Throwable;

/**
 * Tracks {{ nocache }} / @cromNocache regions and CSRF fields for static pages.
 */
final class NocacheManager
{
    public const PLACEHOLDER_PREFIX = '<!--crom-nocache:';

    public const PLACEHOLDER_SUFFIX = '-->';

    private const REGION_PREFIX = 'crom.static.region.';

    /** @var array<string, array<string, mixed>> */
    private array $pending = [];

    private bool $capturing = false;

    public function __construct(private readonly UrlToolkit $urls) {}

    public function enabled(): bool
    {
        return $this->urls->enabled();
    }

    /**
     * Sanitize Blade get_defined_vars() for @cromNocache persistence.
     *
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed>
     */
    public static function bladeViewData(array $vars): array
    {
        unset($vars['__env'], $vars['__data'], $vars['__path'], $vars['app'], $vars['errors']);

        return app(self::class)->sanitize($vars);
    }

    /**
     * Whether the current request should capture regions as placeholders.
     */
    public function capturing(): bool
    {
        return $this->capturing && $this->enabled();
    }

    public function startCapturing(): void
    {
        $this->capturing = true;
        $this->pending = [];
    }

    public function stopCapturing(): void
    {
        $this->capturing = false;
    }

    /**
     * @return list<string>
     */
    public function pendingIds(): array
    {
        return array_keys($this->pending);
    }

    /**
     * Persist pending regions to the cache store (shared by app + file strategies).
     */
    public function persistPending(): void
    {
        foreach ($this->pending as $id => $region) {
            Cache::forever(self::REGION_PREFIX.$id, $region);
        }
    }

    /**
     * Crom template pair: store nodes + context when capturing.
     *
     * @param  array<int, Node>  $nodes
     */
    public function cromRegion(array $nodes, Context $context, Runtime $runtime): string
    {
        if (! $this->capturing()) {
            $context->push([]);

            try {
                return $runtime->renderNodes($nodes, $context);
            } finally {
                $context->pop();
            }
        }

        $id = $this->newId();
        $this->pending[$id] = [
            'type' => 'crom',
            'nodes' => serialize($nodes),
            'data' => $this->sanitize($context->all()),
        ];

        return $this->placeholder($id);
    }

    /**
     * Blade @cromNocache region wrapped in a closure.
     *
     * @param  \Closure(array): string  $render
     * @param  array<string, mixed>  $data
     */
    public function bladeRegion(\Closure $render, array $data = []): string
    {
        if (! $this->capturing()) {
            return $this->invokeBlade($render, $this->liveData($this->sanitize($data)));
        }

        $id = $this->newId();
        $this->pending[$id] = [
            'type' => 'blade',
            'closure' => serialize(new SerializableClosure($render)),
            'data' => $this->sanitize($data),
        ];

        return $this->placeholder($id);
    }

    /**
     * CSRF + form started-token fields (always fresh when capturing).
     */
    public function formSecurityFields(string $startedToken): string
    {
        $csrf = '<input type="hidden" name="_token" value="'.e(csrf_token()).'" autocomplete="off">';
        $started = '<input type="hidden" name="'.e(FormProtector::STARTED_FIELD).'" value="'.e($startedToken).'" autocomplete="off">';

        if (! $this->capturing()) {
            return $csrf.$started;
        }

        $id = $this->newId();
        $this->pending[$id] = ['type' => 'form_security'];

        return $this->placeholder($id);
    }

    public function placeholder(string $id): string
    {
        return self::PLACEHOLDER_PREFIX.$id.self::PLACEHOLDER_SUFFIX;
    }

    /**
     * Replace placeholders in HTML with live region content (app mode / Laravel-served).
     */
    public function replace(string $html): string
    {
        return (string) preg_replace_callback(
            '/'.preg_quote(self::PLACEHOLDER_PREFIX, '/').'([A-Za-z0-9]+)'.preg_quote(self::PLACEHOLDER_SUFFIX, '/').'/',
            function (array $m) {
                return $this->renderRegion($m[1]);
            },
            $html,
        );
    }

    /**
     * Render regions by id (for the /!/crom/nocache JSON endpoint).
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function renderMany(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if ($id !== '') {
                $out[$id] = $this->renderRegion($id);
            }
        }

        return $out;
    }

    public function renderRegion(string $id): string
    {
        $region = $this->pending[$id] ?? Cache::get(self::REGION_PREFIX.$id);
        if (! is_array($region)) {
            return '';
        }

        return match ($region['type'] ?? '') {
            'form_security' => $this->liveFormSecurity(),
            'crom' => $this->renderCrom($region),
            'blade' => $this->renderBlade($region),
            'html' => (string) ($region['html'] ?? ''),
            default => '',
        };
    }

    /**
     * Tiny script that fills placeholders via /!/crom/nocache (file strategy).
     */
    public function clientScript(): string
    {
        $endpoint = json_encode(url('/!/crom/nocache'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return <<<HTML
<script data-crom-nocache>
(function(){
  var ids=[];
  var map={};
  var walker=document.createTreeWalker(document, NodeFilter.SHOW_COMMENT, null);
  var node;
  while(node=walker.nextNode()){
    var t=node.nodeValue||'';
    var m=t.match(/^crom-nocache:([A-Za-z0-9]+)$/);
    if(m){ids.push(m[1]);map[m[1]]=node;}
  }
  if(!ids.length)return;
  fetch({$endpoint},{
    method:'POST',
    headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({regions:ids}),
    credentials:'same-origin'
  }).then(function(r){return r.json()}).then(function(data){
    var regions=data.regions||{};
    ids.forEach(function(id){
      var target=map[id];
      if(!target||regions[id]==null)return;
      var tmp=document.createElement('template');
      tmp.innerHTML=regions[id];
      target.parentNode.insertBefore(tmp.content, target);
      target.parentNode.removeChild(target);
    });
  }).catch(function(){});
})();
</script>
HTML;
    }

    /**
     * Inject the client script before </body> when missing.
     */
    public function ensureClientScript(string $html): string
    {
        if (str_contains($html, 'data-crom-nocache')) {
            return $html;
        }

        $script = $this->clientScript();
        if (stripos($html, '</body>') !== false) {
            return (string) preg_replace('/<\/body>/i', $script.'</body>', $html, 1);
        }

        return $html.$script;
    }

    public function forgetRegions(array $ids): void
    {
        foreach ($ids as $id) {
            Cache::forget(self::REGION_PREFIX.(string) $id);
        }
    }

    public function flushRegions(): void
    {
        // Regions share the app cache; pages own their ids. Full page flush is enough
        // for correctness; orphaned regions expire with cache:clear / forever keys stay
        // until overwritten. Keep a version bump for cheap invalidation of lookups.
        Cache::forever('crom.static.regions.version', (string) Str::ulid());
    }

    private function liveFormSecurity(): string
    {
        $protector = app(FormProtector::class);

        return '<input type="hidden" name="_token" value="'.e(csrf_token()).'" autocomplete="off">'
            .'<input type="hidden" name="'.e(FormProtector::STARTED_FIELD).'" value="'.e($protector->startedToken()).'" autocomplete="off">';
    }

    /**
     * @param  array<string, mixed>  $region
     */
    private function renderCrom(array $region): string
    {
        $nodes = @unserialize((string) ($region['nodes'] ?? ''), ['allowed_classes' => true]);
        if (! is_array($nodes)) {
            return '';
        }

        $data = $this->liveData((array) ($region['data'] ?? []));
        $runtime = app(Runtime::class);
        $context = new Context($data);

        return $runtime->renderNodes($nodes, $context);
    }

    /**
     * @param  array<string, mixed>  $region
     */
    private function renderBlade(array $region): string
    {
        try {
            $closure = unserialize((string) ($region['closure'] ?? ''));
            if ($closure instanceof SerializableClosure) {
                return $this->invokeBlade(
                    $closure->getClosure(),
                    $this->liveData((array) ($region['data'] ?? [])),
                );
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    /**
     * Blade nocache closures echo markup between ?> … <?php; capture it.
     *
     * @param  \Closure(array): mixed  $render
     * @param  array<string, mixed>  $data
     */
    private function invokeBlade(\Closure $render, array $data): string
    {
        ob_start();
        try {
            $returned = $render($data);
            $buffered = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        if ($buffered !== '') {
            return $buffered;
        }

        return is_scalar($returned) || $returned instanceof Stringable ? (string) $returned : '';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function liveData(array $data): array
    {
        $data['csrf_token'] = csrf_token();
        $data['logged_in'] = auth('crom')->check();
        $data['now'] = now();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function sanitize(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (! is_string($key) && ! is_int($key)) {
                continue;
            }
            $sanitized = $this->sanitizeValue($value);
            if ($sanitized !== null || $value === null) {
                $clean[$key] = $sanitized;
            }
        }

        return $clean;
    }

    private function sanitizeValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        if ($value instanceof Arrayable) {
            return $this->sanitize($value->toArray());
        }

        if ($value instanceof JsonSerializable) {
            $json = $value->jsonSerialize();

            return is_array($json) ? $this->sanitize($json) : $this->sanitizeValue($json);
        }

        if (is_array($value)) {
            return $this->sanitize($value);
        }

        return null;
    }

    private function newId(): string
    {
        return (string) Str::lower((string) Str::ulid());
    }
}
