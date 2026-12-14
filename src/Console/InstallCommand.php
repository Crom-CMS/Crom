<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Group;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\FormRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\SettingsRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Contracts\UserRepository;
use Crom\Forms\Form;
use Crom\Navigation\Menu;
use Crom\Settings\Settings;
use Crom\Stores\Drivers;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Sets up Crom in a Laravel application: config, assets, starter content and theme, first user.
 * Safe to run again: existing files and content are left alone unless --force is given.
 */
class InstallCommand extends Command
{
    protected $signature = 'crom:install
        {--force : Overwrite existing config, blueprints and theme files}
        {--no-theme : Skip the starter theme}
        {--no-content : Skip the starter collections, globals and entries}
        {--keep-welcome : Leave the default welcome route in routes/web.php}
        {--name= : Name of the first super admin}
        {--email= : Email of the first super admin}
        {--password= : Password of the first super admin}';

    protected $description = 'Install Crom: config, assets, starter content, theme and the first user';

    /** Overrides the routes file location (tests). */
    public static ?string $routesFile = null;

    private const WELCOME_ROUTE = "/^Route::get\\(\\s*'\\/',\\s*function\\s*\\(\\)\\s*\\{\\s*return\\s+view\\(\\s*'welcome'\\s*\\);\\s*\\}\\s*\\);[ \\t]*$/m";

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->components->info('Installing Crom.');

        $this->publishConfig();
        $this->migrate();
        $this->publishAssets();

        if (! $this->option('no-content')) {
            $this->copyStubs('blueprints', (string) config('crom.paths.blueprints'), 'Blueprints');
            $this->createContent();
        }

        if (! $this->option('no-theme')) {
            $this->copyStubs('views', $this->viewsPath(), 'Starter theme');
        }

        $this->moveRobotsFile();
        $this->handleWelcomeRoute();
        $this->linkStorage();
        $this->createFirstUser();

        $this->newLine();
        $this->components->info('Crom is installed.');
        $this->line('  Control panel: <comment>'.url((string) config('crom.cp.route', 'crom')).'</comment>');
        $this->line('  Templates:     <comment>resources/views/*.crom.html</comment> (Blade versions in resources/views/blade-examples)');
        $this->newLine();

        return self::SUCCESS;
    }

    private function publishConfig(): void
    {
        $target = config_path('crom.php');

        if ($this->files->exists($target) && ! $this->option('force')) {
            $this->components->twoColumnDetail('Config', '<fg=gray>config/crom.php exists, skipped</>');

            return;
        }

        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->copy(__DIR__.'/../../config/crom.php', $target);
        $this->components->twoColumnDetail('Config', '<fg=green>config/crom.php</>');
    }

    private function migrate(): void
    {
        if (! Drivers::usesDatabase()) {
            $this->components->twoColumnDetail('Database', '<fg=gray>file storage, no migrations needed</>');

            return;
        }

        $this->components->twoColumnDetail('Database', '<fg=green>running migrations</>');
        $this->call('migrate', ['--force' => true]);
    }

    private function publishAssets(): void
    {
        $target = public_path('vendor/crom');

        $this->files->ensureDirectoryExists($target);
        $this->files->copyDirectory(__DIR__.'/../../resources/dist', $target);
        $this->components->twoColumnDetail('Control panel assets', '<fg=green>public/vendor/crom</>');
    }

    private function copyStubs(string $stub, string $target, string $label): void
    {
        $source = __DIR__.'/../../stubs/install/'.$stub;
        $created = 0;
        $skipped = 0;

        foreach ($this->files->allFiles($source, true) as $file) {
            $destination = $target.'/'.$file->getRelativePathname();

            if ($this->files->exists($destination) && ! $this->option('force')) {
                $skipped++;

                continue;
            }

            $this->files->ensureDirectoryExists(dirname($destination));
            $this->files->copy($file->getPathname(), $destination);
            $created++;
        }

        $this->components->twoColumnDetail($label, "<fg=green>{$created} files</>".($skipped ? " <fg=gray>({$skipped} existing kept)</>" : ''));
    }

    private function createContent(): void
    {
        $collections = app(CollectionRepository::class);
        $globals = app(GlobalRepository::class);
        $entries = app(EntryRepository::class);

        $collections->find('pages') ?? Collection::make('pages', [
            'title' => 'Pages',
            'route' => '/{parent_uri}/{slug}',
            'structured' => true,
            'root' => true,
            'blueprints' => ['page'],
        ])->save();

        $collections->find('blog') ?? Collection::make('blog', [
            'title' => 'Blog',
            'route' => '/blog/{slug}',
            'dated' => true,
            'template' => 'blog/show',
            'blueprints' => ['post'],
        ])->save();

        if (! app(TaxonomyRepository::class)->find('tags')) {
            Taxonomy::make('tags', ['title' => 'Tags', 'route' => '/blog/tags/{slug}', 'collections' => ['blog']])->save();
        }

        if ($globals->find('settings') === null) {
            GlobalSet::make('settings')
                ->setTitle('Settings')
                ->setData([
                    'site_name' => (string) config('crom.site.name', config('app.name', 'Crom Site')),
                    'tagline' => 'A fresh site built with Crom.',
                    'footer_text' => 'Powered by Crom.',
                    'timezone' => (string) config('app.timezone', 'UTC'),
                    'date_format' => 'Y-m-d',
                    'default_locale' => (string) config('crom.site.locale', 'en'),
                    'social' => [],
                ])
                ->save();
        }

        $settings = app(Settings::class);
        foreach (['email', 'maintenance', 'cp', 'advanced'] as $bag) {
            if (app(SettingsRepository::class)->get($bag) === []) {
                $settings->saveBag($bag, $settings->defaults($bag));
            }
        }

        if (! $this->globalExists('seo')) {
            GlobalSet::make('seo')->setTitle('SEO')->set('title_pattern', '{title} | {site_name}')->save();
        }

        if (app(GroupRepository::class)->find('editors') === null) {
            Group::make('editors', 'Editors', [
                'cp',
                'collections',
                'globals',
                'assets',
                'taxonomies',
                'navigation',
                'forms',
            ])->save();
        }

        $created = 0;

        if ($entries->query()->whereCollection('pages')->count() === 0) {
            $this->entry('pages', 'home', 'Home', [
                'template' => 'home',
                'content' => "Welcome to your new site. Edit this page in the control panel under **Pages → Home**.\n\nTemplates live in `resources/views`.",
            ]);
            $this->entry('pages', 'about', 'About', [
                'content' => "## About us\n\nTell your visitors who you are.",
            ]);
            $this->entry('pages', 'blog', 'Blog', [
                'template' => 'blog/index',
                'content' => 'News and stories.',
            ]);
            $this->entry('pages', 'contact', 'Contact', [
                'template' => 'contact',
                'content' => 'Questions or ideas? Send us a message.',
            ]);
            $this->entry('pages', 'search', 'Search', [
                'template' => 'search',
                'content' => 'Search the site.',
                'seo' => ['noindex' => true],
            ]);
            $created += 5;
        }

        if (! app(FormRepository::class)->find('contact')) {
            Form::make('contact', [
                'title' => 'Contact',
                'success_message' => 'Thanks! We will get back to you soon.',
            ])->save();
        }

        if ($entries->query()->whereCollection('blog')->count() === 0) {
            app(TermRepository::class)->find('tags', 'getting-started')
                ?? Term::make('tags', 'getting-started', ['title' => 'Getting started'])->save();

            $this->entry('blog', 'hello-world', 'Hello world', [
                'excerpt' => 'The first post on this site.',
                'tags' => ['getting-started'],
                'content' => "This is your first post. Write posts in Markdown and add a featured image in the sidebar.\n\n- Publish when you're ready\n- Drafts stay private",
            ], Carbon::today());
            $created++;
        }

        if (! app(MenuRepository::class)->find('main')) {
            $items = collect(['/about', '/blog', '/contact'])
                ->map(fn (string $uri) => $entries->findByUri($uri))
                ->filter()
                ->map(fn (Entry $entry) => ['entry' => $entry->id()])
                ->values()
                ->all();

            Menu::make('main', ['title' => 'Main', 'tree' => $items])->save();
        }

        $this->components->twoColumnDetail('Starter content', $created ? "<fg=green>{$created} entries</>" : '<fg=gray>existing content kept</>');
    }

    private function globalExists(string $handle): bool
    {
        return is_file(rtrim((string) config('crom.paths.content'), '/').'/globals/'.$handle.'.yaml');
    }

    private function entry(string $collection, string $slug, string $title, array $data, ?Carbon $date = null): void
    {
        $entry = Entry::make($collection)->setSlug($slug)->setData(['title' => $title] + $data)->publish();

        if ($date) {
            $entry->setDate($date);
        }

        $entry->save();
    }

    private function moveRobotsFile(): void
    {
        $robots = public_path('robots.txt');

        if (! config('crom.seo.robots', true) || ! $this->files->exists($robots)) {
            return;
        }

        $backup = $robots.'.bak';

        if ($this->files->exists($backup)) {
            $backup = $robots.'.'.date('YmdHis').'.bak';
        }

        $this->files->move($robots, $backup);
        $this->components->twoColumnDetail('robots.txt', '<fg=green>public/robots.txt renamed to '.basename($backup).'</> (Crom serves /robots.txt from the SEO global)');
    }

    private function handleWelcomeRoute(): void
    {
        $file = static::$routesFile ?? base_path('routes/web.php');

        if ($this->option('keep-welcome') || ! $this->files->exists($file)) {
            return;
        }

        $contents = $this->files->get($file);
        $updated = self::commentOutWelcomeRoute($contents);

        if ($updated === null) {
            return;
        }

        $this->components->warn("routes/web.php defines a route for '/' that shows Laravel's welcome page, so Crom's home page won't be reachable.");

        if ($this->input->isInteractive() && ! $this->confirm('Comment out the welcome route?', true)) {
            $this->components->twoColumnDetail('Welcome route', '<fg=yellow>kept, remove it to show the Crom home page</>');

            return;
        }

        $this->files->put($file, $updated);
        $this->components->twoColumnDetail('Welcome route', '<fg=green>commented out in routes/web.php</>');
    }

    /**
     * The routes file with Laravel's default welcome route commented out, or null when it isn't there.
     */
    public static function commentOutWelcomeRoute(string $contents): ?string
    {
        if (! preg_match(self::WELCOME_ROUTE, $contents, $match)) {
            return null;
        }

        $commented = '// Disabled by crom:install so Crom can serve the home page.'."\n"
            .implode("\n", array_map(fn ($line) => '// '.$line, explode("\n", $match[0])));

        return str_replace($match[0], $commented, $contents);
    }

    private function linkStorage(): void
    {
        $link = public_path('storage');

        if ($this->files->exists($link)) {
            $this->components->twoColumnDetail('Storage link', '<fg=gray>public/storage exists</>');

            return;
        }

        try {
            $this->files->link(storage_path('app/public'), $link);
        } catch (Throwable) {
            // Reported below.
        }

        if ($this->files->exists($link)) {
            $this->components->twoColumnDetail('Storage link', '<fg=green>public/storage</>');

            return;
        }

        $this->components->warn('Could not create the public/storage link, so uploaded assets won\'t be reachable yet.');
        $this->line('  Some shared hosts disable symlinks. Either:');
        $this->line('  - create the link from your host\'s file manager or terminal: public/storage → storage/app/public, or');
        $this->line('  - point Crom at a disk inside public/: add a disk with root public_path(\'uploads\') and url env(\'APP_URL\').\'/uploads\'');
        $this->line('    to config/filesystems.php and set crom.assets.disk to it.');
    }

    private function createFirstUser(): void
    {
        if (app(UserRepository::class)->count() > 0) {
            $this->components->twoColumnDetail('Users', '<fg=gray>users exist, skipped</>');

            return;
        }

        $email = $this->option('email');

        if (! $email && ! $this->input->isInteractive()) {
            $this->components->warn('No user created. Run php artisan crom:make-user to create your first super admin.');

            return;
        }

        $this->newLine();
        $this->components->info('Create your first super admin.');

        $arguments = array_filter([
            'email' => $email,
            '--name' => $this->option('name'),
            '--password' => $this->option('password'),
        ]);

        if ($this->call('crom:make-user', $arguments) !== self::SUCCESS) {
            $this->components->warn('Run php artisan crom:make-user to try again.');
        }
    }

    private function viewsPath(): string
    {
        return (string) (config('view.paths')[0] ?? resource_path('views'));
    }
}
