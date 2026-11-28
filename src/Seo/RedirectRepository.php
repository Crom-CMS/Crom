<?php

declare(strict_types=1);

namespace Crom\Seo;

use Crom\Events\RedirectSaved;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;

/**
 * Redirects stored in content/redirects.yaml as a list of { from, to, status, enabled }.
 */
class RedirectRepository
{
    public function __construct(private readonly string $path) {}

    /**
     * @return Collection<int, Redirect>
     */
    public function all(): Collection
    {
        if (! is_file($this->path)) {
            return collect();
        }

        $data = Yaml::parseFile($this->path);
        $items = is_array($data['redirects'] ?? null) ? $data['redirects'] : (array_is_list($data) ? $data : []);

        return collect($items)
            ->map(fn ($row) => is_array($row) ? Redirect::fromArray($row) : null)
            ->filter()
            ->values();
    }

    public function find(string $from): ?Redirect
    {
        $from = Redirect::normalizeUri($from);
        if ($from === null) {
            return null;
        }

        return $this->all()->first(fn (Redirect $redirect) => $redirect->enabled && $redirect->from === $from);
    }

    /**
     * @param  array<int, array<string, mixed>|Redirect>  $redirects
     */
    public function saveAll(array $redirects): void
    {
        $rows = [];
        foreach ($redirects as $redirect) {
            $item = $redirect instanceof Redirect ? $redirect : Redirect::fromArray((array) $redirect);
            if ($item) {
                $rows[] = $item->toArray();
            }
        }

        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($this->path, Yaml::dump(['redirects' => array_values($rows)]));
    }

    public function put(Redirect $redirect): void
    {
        $all = $this->all()->reject(fn (Redirect $existing) => $existing->from === $redirect->from)->values();
        $all->push($redirect);
        $this->saveAll($all->all());
        Event::dispatch(new RedirectSaved($redirect));
    }

    public function delete(string $from): void
    {
        $from = Redirect::normalizeUri($from);
        if ($from === null) {
            return;
        }

        $this->saveAll($this->all()->reject(fn (Redirect $redirect) => $redirect->from === $from)->all());
    }
}
