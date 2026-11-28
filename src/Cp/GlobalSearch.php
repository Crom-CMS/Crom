<?php

declare(strict_types=1);

namespace Crom\Cp;

use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\FormRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Resources\ResourceManager;
use Crom\Search\SearchManager;

/**
 * Cross-resource CP search for the command palette (⌘K).
 */
final class GlobalSearch
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly GlobalRepository $globals,
        private readonly TaxonomyRepository $taxonomies,
        private readonly FormRepository $forms,
        private readonly SearchManager $search,
        private readonly ResourceManager $resources,
    ) {}

    /**
     * @return list<array{type: string, title: string, subtitle: string, url: string}>
     */
    public function search(User $user, string $query, int $limit = 12): array
    {
        $query = trim($query);
        $results = [];

        foreach ($this->collections->all() as $collection) {
            if (! $user->can('collections.'.$collection->handle().'.view')) {
                continue;
            }

            if ($query === '' || str_contains(mb_strtolower($collection->title()), mb_strtolower($query))
                || str_contains(mb_strtolower($collection->handle()), mb_strtolower($query))) {
                $results[] = [
                    'type' => 'collection',
                    'title' => $collection->title(),
                    'subtitle' => __('Collection'),
                    'url' => route('crom.collections.show', $collection->handle()),
                ];
            }
        }

        if ($query !== '') {
            $found = false;

            if ($this->search->enabled() && ($index = $this->search->defaultIndex())) {
                foreach ($this->search->search($index, $query, '*', 40) as $hit) {
                    if ($hit->resultType !== 'entry') {
                        continue;
                    }

                    $entry = $this->entries->find($hit->reference);

                    if (! $entry || ! $user->can('collections.'.$entry->collectionHandle().'.view')) {
                        continue;
                    }

                    $found = true;
                    $results[] = [
                        'type' => 'entry',
                        'title' => $entry->title(),
                        'subtitle' => ($entry->collection()?->title() ?? $entry->collectionHandle()).' · '.$entry->status(),
                        'url' => route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]),
                    ];
                }
            }

            if (! $found) {
                $entryQuery = $this->entries->query()->whereSite('*')->where('title', 'like', '%'.$query.'%')->orderBy('updated_at', 'desc')->limit(40);

                foreach ($entryQuery->get() as $entry) {
                    if (! $user->can('collections.'.$entry->collectionHandle().'.view')) {
                        continue;
                    }

                    $results[] = [
                        'type' => 'entry',
                        'title' => $entry->title(),
                        'subtitle' => ($entry->collection()?->title() ?? $entry->collectionHandle()).' · '.$entry->status(),
                        'url' => route('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]),
                    ];
                }
            }
        }

        if ($user->can('globals')) {
            foreach ($this->globals->all() as $global) {
                if ($query === '' || str_contains(mb_strtolower($global->title()), mb_strtolower($query))
                    || str_contains(mb_strtolower($global->handle()), mb_strtolower($query))) {
                    $results[] = [
                        'type' => 'global',
                        'title' => $global->title(),
                        'subtitle' => __('Global'),
                        'url' => route('crom.globals.edit', $global->handle()),
                    ];
                }
            }
        }

        if ($user->can('taxonomies')) {
            foreach ($this->taxonomies->all() as $taxonomy) {
                if ($query === '' || str_contains(mb_strtolower($taxonomy->title()), mb_strtolower($query))
                    || str_contains(mb_strtolower($taxonomy->handle()), mb_strtolower($query))) {
                    $results[] = [
                        'type' => 'taxonomy',
                        'title' => $taxonomy->title(),
                        'subtitle' => __('Taxonomy'),
                        'url' => route('crom.taxonomies.show', $taxonomy->handle()),
                    ];
                }
            }
        }

        if ($user->can('forms')) {
            foreach ($this->forms->all() as $form) {
                if ($query === '' || str_contains(mb_strtolower($form->title()), mb_strtolower($query))
                    || str_contains(mb_strtolower($form->handle()), mb_strtolower($query))) {
                    $results[] = [
                        'type' => 'form',
                        'title' => $form->title(),
                        'subtitle' => __('Form'),
                        'url' => route('crom.forms.show', $form->handle()),
                    ];
                }
            }
        }

        foreach ($this->resources->all() as $resource) {
            if (! $user->can('resources.'.$resource->handle().'.view')) {
                continue;
            }

            if ($query === '' || str_contains(mb_strtolower($resource->title()), mb_strtolower($query))
                || str_contains(mb_strtolower($resource->handle()), mb_strtolower($query))) {
                $results[] = [
                    'type' => 'resource',
                    'title' => $resource->title(),
                    'subtitle' => __('Resource'),
                    'url' => route('crom.resources.show', $resource->handle()),
                ];
            }

            if ($query !== '') {
                $q = $resource->query();
                $fields = $resource->searchFields();
                $q->where(function ($builder) use ($fields, $query) {
                    foreach ($fields as $i => $field) {
                        $method = $i === 0 ? 'where' : 'orWhere';
                        $builder->{$method}($field, 'like', '%'.$query.'%');
                    }
                });

                foreach ($q->orderBy($resource->titleField())->limit(8)->get() as $model) {
                    $results[] = [
                        'type' => 'resource-item',
                        'title' => $resource->titleOf($model),
                        'subtitle' => $resource->title(),
                        'url' => route('crom.resources.edit', [$resource->handle(), $model->getKey()]),
                    ];
                }
            }
        }

        $static = [
            ['type' => 'page', 'title' => __('Dashboard'), 'subtitle' => __('Go to'), 'url' => route('crom.dashboard'), 'keys' => ['dashboard', 'home']],
            ['type' => 'page', 'title' => __('Assets'), 'subtitle' => __('Go to'), 'url' => route('crom.assets.index'), 'keys' => ['assets', 'media'], 'can' => 'assets'],
            ['type' => 'page', 'title' => __('Utilities'), 'subtitle' => __('Go to'), 'url' => route('crom.utilities.index'), 'keys' => ['utilities', 'cache'], 'can' => 'utilities'],
            ['type' => 'page', 'title' => __('Redirects'), 'subtitle' => __('Go to'), 'url' => route('crom.redirects.index'), 'keys' => ['redirects', 'seo', '404'], 'can' => 'seo'],
            ['type' => 'page', 'title' => __('SEO health'), 'subtitle' => __('Go to'), 'url' => route('crom.seo-health'), 'keys' => ['seo', 'health', 'audit'], 'can' => 'seo.health.view'],
            ['type' => 'page', 'title' => __('Git'), 'subtitle' => __('Go to'), 'url' => route('crom.git'), 'keys' => ['git', 'commit', 'push'], 'can' => 'git.view'],
            ['type' => 'page', 'title' => __('Add-ons'), 'subtitle' => __('Go to'), 'url' => route('crom.addons.index'), 'keys' => ['addons', 'plugins', 'packages'], 'can' => 'addons.view'],
            ['type' => 'page', 'title' => __('Import'), 'subtitle' => __('Go to'), 'url' => route('crom.import.index'), 'keys' => ['import', 'wordpress', 'csv', 'export'], 'can' => 'import'],
            ['type' => 'page', 'title' => __('Backups'), 'subtitle' => __('Go to'), 'url' => route('crom.backups.index'), 'keys' => ['backups', 'restore'], 'can' => 'backups'],
            ['type' => 'page', 'title' => __('Health'), 'subtitle' => __('Go to'), 'url' => route('crom.health'), 'keys' => ['health', 'doctor'], 'can' => 'health.view'],
            ['type' => 'page', 'title' => __('Users'), 'subtitle' => __('Go to'), 'url' => route('crom.users.index'), 'keys' => ['users'], 'can' => 'users'],
        ];

        foreach ($static as $item) {
            if (isset($item['can']) && ! $user->can($item['can'])) {
                continue;
            }

            $haystack = mb_strtolower($item['title'].' '.implode(' ', $item['keys']));
            if ($query === '' || str_contains($haystack, mb_strtolower($query))) {
                $results[] = [
                    'type' => $item['type'],
                    'title' => $item['title'],
                    'subtitle' => $item['subtitle'],
                    'url' => $item['url'],
                ];
            }
        }

        return array_slice($results, 0, $limit);
    }
}
