<?php

declare(strict_types=1);

namespace Crom\Stores;

use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\SubmissionRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Contracts\UserRepository;
use Crom\Stores\Database\DatabaseAssetRepository;
use Crom\Stores\Database\DatabaseCollectionRepository;
use Crom\Stores\Database\DatabaseEntryRepository;
use Crom\Stores\Database\DatabaseGlobalRepository;
use Crom\Stores\Database\DatabaseMenuRepository;
use Crom\Stores\Database\DatabaseSubmissionRepository;
use Crom\Stores\Database\DatabaseTaxonomyRepository;
use Crom\Stores\Database\DatabaseTermRepository;
use Crom\Stores\Database\DatabaseUserRepository;
use Crom\Stores\File\EntryFiles;
use Crom\Stores\File\FileAssetRepository;
use Crom\Stores\File\FileCollectionRepository;
use Crom\Stores\File\FileEntryRepository;
use Crom\Stores\File\FileGlobalRepository;
use Crom\Stores\File\FileMenuRepository;
use Crom\Stores\File\FileSubmissionRepository;
use Crom\Stores\File\FileTaxonomyRepository;
use Crom\Stores\File\FileTermRepository;
use Crom\Stores\File\FileUserRepository;
use Crom\Index\EntryIndex;
use Crom\Routing\UriBuilder;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
/**
 * Copies content between file and database drivers without changing the active config.
 */
final class ContentConverter
{
    public const REPOSITORIES = [
        'collections',
        'globals',
        'taxonomies',
        'navigation',
        'entries',
        'terms',
        'users',
        'submissions',
        'assets',
    ];

    public function __construct(private readonly Application $app) {}

    /**
     * @param  list<string>|null  $only
     * @return array<string, int>
     */
    public function toDatabase(?array $only = null): array
    {
        return $this->copy(Drivers::FILE, Drivers::DATABASE, $only);
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, int>
     */
    public function toFiles(?array $only = null): array
    {
        return $this->copy(Drivers::DATABASE, Drivers::FILE, $only);
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, int>
     */
    private function copy(string $from, string $to, ?array $only): array
    {
        $repos = $only ? array_values(array_intersect(self::REPOSITORIES, $only)) : self::REPOSITORIES;
        $counts = [];

        foreach ($repos as $repo) {
            $counts[$repo] = match ($repo) {
                'collections' => $this->copyCollections($this->collections($from), $this->collections($to)),
                'globals' => $this->copyGlobals($this->globals($from), $this->globals($to)),
                'taxonomies' => $this->copyTaxonomies($this->taxonomies($from), $this->taxonomies($to)),
                'navigation' => $this->copyMenus($this->menus($from), $this->menus($to)),
                'entries' => $this->copyEntries($this->entries($from), $this->entries($to)),
                'terms' => $this->copyTerms($this->terms($from), $this->terms($to), $this->taxonomies($from)),
                'users' => $this->copyUsers($this->users($from), $this->users($to)),
                'submissions' => $this->copySubmissions($this->submissions($from), $this->submissions($to)),
                'assets' => $this->copyAssets($this->assets($from), $this->assets($to)),
                default => 0,
            };
        }

        return $counts;
    }

    private function copyCollections(CollectionRepository $from, CollectionRepository $to): int
    {
        $count = 0;
        foreach ($from->all() as $collection) {
            $to->save($collection);
            $count++;
        }

        return $count;
    }

    private function copyGlobals(GlobalRepository $from, GlobalRepository $to): int
    {
        $count = 0;

        if ($from instanceof FileGlobalRepository) {
            foreach (glob($this->content().'/globals/*.yaml') ?: [] as $file) {
                $handle = basename($file, '.yaml');
                if ($global = $from->find($handle)) {
                    $to->save($global);
                    $count++;
                }
            }

            return $count;
        }

        foreach ($this->connection()->table('crom_globals')->pluck('handle') as $handle) {
            if ($global = $from->find((string) $handle)) {
                $to->save($global);
                $count++;
            }
        }

        return $count;
    }

    private function copyTaxonomies(TaxonomyRepository $from, TaxonomyRepository $to): int
    {
        $count = 0;
        foreach ($from->all() as $taxonomy) {
            $to->save($taxonomy);
            $count++;
        }

        return $count;
    }

    private function copyMenus(MenuRepository $from, MenuRepository $to): int
    {
        $count = 0;
        foreach ($from->all() as $menu) {
            $to->save($menu);
            $count++;
        }

        return $count;
    }

    private function copyEntries(EntryRepository $from, EntryRepository $to): int
    {
        $count = 0;
        foreach ($from->query()->limit(null)->get() as $entry) {
            $to->save($entry);
            $count++;
        }

        return $count;
    }

    private function copyTerms(TermRepository $from, TermRepository $to, TaxonomyRepository $taxonomies): int
    {
        $count = 0;
        foreach ($taxonomies->all() as $taxonomy) {
            foreach ($from->all($taxonomy->handle()) as $term) {
                $to->save($term);
                $count++;
            }
        }

        return $count;
    }

    private function copyUsers(UserRepository $from, UserRepository $to): int
    {
        $count = 0;
        foreach ($from->all() as $user) {
            $to->save($user);
            $count++;
        }

        return $count;
    }

    private function copySubmissions(SubmissionRepository $from, SubmissionRepository $to): int
    {
        $count = 0;
        foreach ($this->app->make(\Crom\Contracts\FormRepository::class)->all() as $form) {
            foreach ($from->all($form->handle()) as $submission) {
                $to->save($submission);
                $count++;
            }
        }

        return $count;
    }

    private function copyAssets(AssetRepository $from, AssetRepository $to): int
    {
        $count = 0;
        $walk = function (string $folder) use (&$walk, $from, $to, &$count): void {
            foreach ($from->in($folder) as $asset) {
                $to->save($asset);
                $count++;
            }
            foreach ($from->folders($folder) as $child) {
                $walk($child);
            }
        };
        $walk('');

        return $count;
    }

    private function connection(): ConnectionInterface
    {
        return $this->app['db']->connection(config('crom.database.connection'));
    }

    private function content(): string
    {
        return (string) config('crom.paths.content');
    }

    private function collections(string $driver): CollectionRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseCollectionRepository($this->connection())
            : new FileCollectionRepository($this->content());
    }

    private function globals(string $driver): GlobalRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseGlobalRepository($this->connection(), $this->app['events'])
            : new FileGlobalRepository($this->content(), $this->app['events']);
    }

    private function taxonomies(string $driver): TaxonomyRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseTaxonomyRepository($this->connection())
            : new FileTaxonomyRepository($this->content());
    }

    private function menus(string $driver): MenuRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseMenuRepository($this->connection())
            : new FileMenuRepository($this->content());
    }

    private function terms(string $driver): TermRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseTermRepository($this->connection())
            : new FileTermRepository($this->content());
    }

    private function users(string $driver): UserRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseUserRepository($this->connection(), $this->app['events'])
            : new FileUserRepository($this->content(), $this->app['events']);
    }

    private function submissions(string $driver): SubmissionRepository
    {
        return $driver === Drivers::DATABASE
            ? new DatabaseSubmissionRepository($this->connection())
            : new FileSubmissionRepository((string) (config('crom.paths.submissions') ?: storage_path('crom/submissions')));
    }

    private function assets(string $driver): AssetRepository
    {
        $args = [
            $this->app['filesystem'],
            (string) config('crom.assets.disk', 'public'),
            (string) config('crom.assets.path', 'assets'),
            (array) config('crom.assets.allowed_extensions', []),
            $this->app['events'],
        ];

        return $driver === Drivers::DATABASE
            ? new DatabaseAssetRepository(...[...$args, $this->connection()])
            : new FileAssetRepository(...$args);
    }

    private function entries(string $driver): EntryRepository
    {
        $collections = $this->collections($driver);
        $uri = $this->app->make(UriBuilder::class);

        if ($driver === Drivers::DATABASE) {
            return new DatabaseEntryRepository($collections, $uri, $this->app['events'], $this->connection());
        }

        $files = new EntryFiles($this->content());
        $index = new EntryIndex(
            $collections,
            $files,
            $uri,
            $this->app['cache'],
            config('crom.index.cache_store'),
            false,
        );

        return new FileEntryRepository($collections, $uri, $this->app['events'], $index, $files);
    }
}
