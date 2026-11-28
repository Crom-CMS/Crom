<?php

use Crom\Console\InstallCommand;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\UserRepository;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Facades\Crom;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

const DEFAULT_ROUTES = <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

PHP;

beforeEach(function () {
    $this->app->usePublicPath($this->sandbox.'/public');
    $this->app->useConfigPath($this->sandbox.'/config');
    File::ensureDirectoryExists($this->sandbox.'/public');
    File::put($this->sandbox.'/public/robots.txt', "User-agent: *\nDisallow:\n");
    File::ensureDirectoryExists($this->sandbox.'/routes');
    File::put($this->sandbox.'/routes/web.php', DEFAULT_ROUTES);
    InstallCommand::$routesFile = $this->sandbox.'/routes/web.php';
    config(['crom.site.name' => 'Moonbase']);
});

afterEach(function () {
    InstallCommand::$routesFile = null;
});

function install(array $options = []): void
{
    test()->artisan('crom:install', $options + [
        '--name' => 'Ada',
        '--email' => 'ada@example.com',
        '--password' => 'secret-password',
        '--no-interaction' => true,
    ])->assertSuccessful();
}

it('installs config, assets, content, theme and the first user', function (string $driver) {
    useDriver($driver);
    install();

    $views = config('view.paths')[0];

    expect(File::exists($this->sandbox.'/config/crom.php'))->toBeTrue()
        ->and(File::exists($this->sandbox.'/public/vendor/crom/crom.css'))->toBeTrue()
        ->and(File::exists($this->sandbox.'/public/vendor/crom/crom.js'))->toBeTrue()
        ->and(File::exists($views.'/layout.crom.html'))->toBeTrue()
        ->and(File::exists($views.'/blog/show.crom.html'))->toBeTrue()
        ->and(File::exists($views.'/blade-examples/blog/show.blade.php'))->toBeTrue()
        ->and(File::exists(config('crom.paths.blueprints').'/collections/blog/post.yaml'))->toBeTrue()
        ->and(File::exists($this->sandbox.'/public/robots.txt'))->toBeFalse()
        ->and(File::exists($this->sandbox.'/public/robots.txt.bak'))->toBeTrue()
        ->and(File::get($this->sandbox.'/routes/web.php'))->toContain("// Route::get('/', function () {")
        ->and(File::exists($this->sandbox.'/public/storage'))->toBeTrue();

    $user = app(UserRepository::class)->findByEmail('ada@example.com');
    expect($user?->isSuper())->toBeTrue()
        ->and(Crom::collection('pages')?->structured())->toBeTrue()
        ->and(Crom::collection('blog')?->dated())->toBeTrue()
        ->and(Crom::entries('pages')->count())->toBe(5)
        ->and(Crom::entries('blog')->count())->toBe(1);

    $this->get('/')->assertOk()
        ->assertSee('<title>Moonbase</title>', false)
        ->assertSee('A fresh site built with Crom.')
        ->assertSee('Hello world')
        ->assertSee('href="/about"', false);

    $this->get('/about')->assertOk()->assertSee('<title>About | Moonbase</title>', false);
    $this->get('/blog')->assertOk()->assertSee('Hello world')->assertSee('The first post on this site.');
    $this->get('/blog/hello-world')->assertOk()->assertSee('<h1 class="mt-4 text-4xl font-bold tracking-tight text-zinc-900">Hello world</h1>', false);
    $this->get('/nope')->assertNotFound()->assertSee('Page not found');
    $this->get('/sitemap.xml')->assertOk()->assertSee('http://localhost/blog/hello-world')->assertSee('http://localhost/blog/tags/getting-started');
    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: http://localhost/sitemap.xml');

    expect(Crom::nav('main')->map->title()->all())->toBe(['About', 'Blog', 'Contact']);
    $this->get('/about')->assertSee('href="/about"', false)->assertSee('aria-current="page"', false);

    $this->get('/contact')->assertOk()->assertSee('action="http://localhost/!/crom/forms/contact"', false)->assertSee('name="message"', false);
    $this->from('/contact')->post('/!/crom/forms/contact', ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello'])
        ->assertRedirect('/contact#form-contact');
    $this->get('/contact')->assertSee('Thanks! We will get back to you soon.');
    expect(Crom::form('contact')->submissionCount())->toBe(1);

    expect(Crom::taxonomy('tags')?->route())->toBe('/blog/tags/{slug}')
        ->and(Crom::entries('blog')->first()->get('tags'))->toBe(['getting-started']);
    $this->get('/blog/hello-world')->assertSee('href="/blog/tags/getting-started"', false)->assertSee('#Getting started');
    $this->get('/blog/tags/getting-started')->assertOk()
        ->assertSee('<title>Getting started | Moonbase</title>', false)
        ->assertSee('Hello world');
})->with('drivers');

it('can run again without touching existing content or files', function () {
    install();
    $views = config('view.paths')[0];
    File::put($views.'/default.crom.html', 'customised');
    Crom::entries('blog')->first()->set('title', 'Edited')->save();

    $this->artisan('crom:install', ['--no-interaction' => true])->assertSuccessful();

    expect(File::get($views.'/default.crom.html'))->toBe('customised')
        ->and(Crom::entries('blog')->count())->toBe(1)
        ->and(Crom::entries('blog')->first()->title())->toBe('Edited')
        ->and(Crom::entries('pages')->count())->toBe(5)
        ->and(app(UserRepository::class)->count())->toBe(1);
});

it('keeps the welcome route when asked', function () {
    install(['--keep-welcome' => true]);

    expect(File::get($this->sandbox.'/routes/web.php'))->toBe(DEFAULT_ROUTES);
});

it('comments out only the default welcome route', function () {
    $updated = InstallCommand::commentOutWelcomeRoute(DEFAULT_ROUTES);

    expect($updated)->toContain("// Route::get('/', function () {\n//     return view('welcome');\n// });")
        ->and($updated)->toContain('use Illuminate\Support\Facades\Route;')
        ->and(InstallCommand::commentOutWelcomeRoute("<?php\nRoute::get('/', HomeController::class);\n"))->toBeNull();
});

it('asks for the first user interactively', function () {
    $this->artisan('crom:install', ['--keep-welcome' => true])
        ->expectsQuestion('Email address', 'grace@example.com')
        ->expectsQuestion('Name', 'Grace')
        ->expectsQuestion('Password (at least 8 characters)', 'another-password')
        ->assertSuccessful();

    expect(app(UserRepository::class)->findByEmail('grace@example.com')?->name())->toBe('Grace');
});

it('creates users with crom:make-user', function () {
    $this->artisan('crom:make-user', ['email' => 'ed@example.com', '--name' => 'Ed', '--password' => 'secret-password', '--no-interaction' => true])
        ->assertSuccessful();
    $this->artisan('crom:make-user', ['email' => 'ro@example.com', '--name' => 'Ro', '--password' => 'secret-password', '--regular' => true, '--no-interaction' => true])
        ->assertSuccessful();

    expect(app(UserRepository::class)->findByEmail('ed@example.com')->isSuper())->toBeTrue()
        ->and(app(UserRepository::class)->findByEmail('ro@example.com')->isSuper())->toBeFalse();

    $this->artisan('crom:make-user', ['email' => 'ed@example.com', '--name' => 'Ed', '--password' => 'secret-password', '--no-interaction' => true])
        ->expectsOutputToContain('already exists')
        ->assertFailed();
    $this->artisan('crom:make-user', ['email' => 'not-an-email', '--name' => 'X', '--password' => 'short', '--no-interaction' => true])
        ->assertFailed();
});

it('renders the Blade version of the starter theme', function () {
    install();
    $views = config('view.paths')[0];

    foreach (File::allFiles($views.'/blade-examples') as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $target = $views.'/'.$file->getRelativePathname();
        File::ensureDirectoryExists(dirname($target));
        File::move($file->getPathname(), $target);
        File::delete(str_replace('.blade.php', '.crom.html', $target));
    }

    $this->get('/')->assertOk()
        ->assertSee('<title>Moonbase</title>', false)
        ->assertSee('A fresh site built with Crom.')
        ->assertSee('Hello world')
        ->assertSee('href="/about"', false);
    $this->get('/blog')->assertOk()->assertSee('The first post on this site.');
    $this->get('/blog/hello-world')->assertOk()->assertSee('Hello world')->assertSee('min read')->assertSee('#Getting started');
    $this->get('/blog/tags/getting-started')->assertOk()->assertSee('#Getting started')->assertSee('Hello world');
    $this->get('/about')->assertSee('href="/blog"', false)->assertSee('aria-current="page"', false);
    $this->get('/contact')->assertOk()->assertSee('id="form-contact"', false)->assertSee('name="email"', false);
    $this->get('/nope')->assertNotFound()->assertSee('Page not found');
});

it('meets the done criteria: publish a post with an image and serve it with correct SEO', function (string $driver, string $engine) {
    useDriver($driver);
    install();

    if ($engine === 'blade') {
        $views = config('view.paths')[0];
        File::copy($views.'/blade-examples/layout.blade.php', $views.'/layout.blade.php');
        File::copy($views.'/blade-examples/blog/show.blade.php', $views.'/blog/show.blade.php');
        File::copyDirectory($views.'/blade-examples/partials', $views.'/partials');
        File::delete([$views.'/layout.crom.html', $views.'/blog/show.crom.html']);
    }

    loginToCp(app(UserRepository::class)->findByEmail('ada@example.com'));
    $image = app(AssetRepository::class)->upload(UploadedFile::fake()->image('launch.jpg', 1200, 630), '');
    $image->set('alt', 'Launch day')->save();

    Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'We launched')
        ->set('values.slug', 'we-launched')
        ->set('values.excerpt', 'Big news.')
        ->set('values.content', 'Today we **launched**.')
        ->set('values.image', ['launch.jpg'])
        ->set('values.seo.description', 'Our launch announcement.')
        ->call('publish')
        ->assertHasNoErrors();

    auth('crom')->logout();

    $this->get('/blog/we-launched')->assertOk()
        ->assertSee('We launched')
        ->assertSee('<strong>launched</strong>', false)
        ->assertSee('src="'.$image->url().'"', false)
        ->assertSee('<title>We launched | Moonbase</title>', false)
        ->assertSee('<meta name="description" content="Our launch announcement.">', false)
        ->assertSee('<link rel="canonical" href="http://localhost/blog/we-launched">', false)
        ->assertSee('<meta property="og:title" content="We launched">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<meta property="og:image" content="'.$image->url().'">', false);

    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>http://localhost/blog/we-launched</loc>', false);
    $this->get('/')->assertOk()->assertSee('We launched');
})->with('drivers')->with(['crom', 'blade']);
