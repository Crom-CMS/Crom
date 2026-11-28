<?php

declare(strict_types=1);

namespace Crom\View;

use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Contracts\GlobalRepository;
use Crom\Sites\Site;
use Crom\Sites\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Fluent;

/**
 * Builds the variables available to front-end templates.
 *
 * Precedence, lowest to highest: globals by handle, the entry's fields, then
 * the reserved keys (entry, site, sites, globals, current_uri, current_url, now, logged_in).
 */
class Cascade
{
    public const RESERVED = ['entry', 'site', 'sites', 'globals', 'current_uri', 'current_url', 'now', 'logged_in', 'get'];

    public function __construct(
        private readonly GlobalRepository $globals,
        private readonly Sites $sites,
    ) {}

    public function make(?Entry $entry, Request $request): array
    {
        $globals = $this->globals->all()->map(fn (GlobalSet $global) => $global->augmented());

        $data = $globals->all();

        if ($entry) {
            $data = array_merge($data, $entry->augmented()->all());
        }

        $site = $this->site();

        return array_merge($data, [
            'entry' => $entry,
            'site' => $site,
            'sites' => $this->sites->all()->values()->map(fn (Site $s) => new Fluent($s->toArray()))->all(),
            'globals' => $globals,
            'current_uri' => '/'.ltrim($request->path(), '/'),
            'current_url' => $request->url(),
            'now' => Carbon::now(),
            'logged_in' => Auth::guard('crom')->check(),
            'get' => $request->query(),
        ]);
    }

    public function site(): Fluent
    {
        $site = $this->sites->current();

        return new Fluent([
            'handle' => $site->handle(),
            'name' => $site->name(),
            'url' => rtrim($site->absoluteUrl(), '/'),
            'locale' => $site->locale(),
            'lang' => $site->lang(),
            'direction' => $site->direction(),
        ]);
    }
}
