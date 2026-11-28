<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Entry;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Sites\Sites;
use Illuminate\Contracts\View\View;

/**
 * Translation status matrix: entries × sites.
 */
class TranslationsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly EntryRepository $entries,
        private readonly Sites $sites,
    ) {}

    public function __invoke(string $collection): View
    {
        $this->authorize('collections.'.$collection.'.view');
        $model = $this->collections->find($collection) ?? abort(404);
        abort_unless($this->sites->enabled(), 404);

        $origins = $this->entries->query()
            ->whereSite('*')
            ->whereCollection($collection)
            ->get()
            ->filter(fn (Entry $e) => ! $e->originId())
            ->sortBy(fn (Entry $e) => $e->title())
            ->values();

        $rows = [];

        foreach ($origins as $origin) {
            $cells = [];

            foreach ($this->sites->all() as $site) {
                $loc = $origin->localization($site->handle());
                $status = 'missing';

                if ($loc) {
                    $status = $loc->status();
                    if ($loc->originId() && $origin->updatedAt() && $loc->updatedAt()
                        && $origin->updatedAt()->gt($loc->updatedAt())) {
                        $status = 'outdated';
                    }
                }

                $cells[$site->handle()] = [
                    'status' => $status,
                    'entry_id' => $loc?->id(),
                ];
            }

            $rows[] = [
                'origin' => $origin,
                'cells' => $cells,
            ];
        }

        return view('crom::cp.translations', [
            'collection' => $model,
            'sites' => $this->sites->all(),
            'rows' => $rows,
        ]);
    }
}
