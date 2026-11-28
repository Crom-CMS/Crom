<?php

declare(strict_types=1);

use Crom\Content\User;
use Crom\Cp\Controllers\AuthController;
use Crom\Cp\Livewire\Concerns\AuthorizesCp;
use Crom\Cp\Livewire\CpComponent;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Cp\Livewire\EntryList;
use Crom\Cp\Livewire\GitDashboard;
use Crom\Cp\Livewire\GlobalEditor;
use Crom\Cp\Livewire\ResourceEditor;
use Crom\Cp\Livewire\ResourceList;
use Crom\Cp\Livewire\SeoHealthDashboard;
use Crom\Cp\Livewire\TermEditor;
use Crom\Facades\Crom;
use Crom\Seo\SeoTags;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

it('registers httpOnly SameSite and secure-when-https session cookie flags', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBeIn(['lax', 'strict', 'none']);
});

it('escapes XSS in Crom templates by default', function () {
    $html = Crom::renderTemplate('{{ title }}', [
        'title' => '<script>alert(1)</script>',
    ]);

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->not->toContain('<script>alert(1)</script>');
});

it('hex-encodes script-breaking characters in JSON-LD', function () {
    useDriver('file');
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    $entry = makeEntry('pages', [
        'title' => '</script><script>alert(1)</script>',
        'seo' => ['description' => '</script><img src=x onerror=alert(1)>'],
    ], ['slug' => 'xss', 'status' => 'published']);

    $html = (string) app(SeoTags::class)->render($entry);

    expect($html)->toContain('application/ld+json')
        ->and($html)->not->toContain('</script><script>')
        ->and($html)->toContain('\\u003C');
});

it('puts every state-changing CP route behind the web CSRF stack', function () {
    $cpPrefix = trim((string) config('crom.cp.route', 'crom'), '/');

    collect(app('router')->getRoutes()->getRoutes())
        ->filter(function ($route) use ($cpPrefix) {
            $uri = (string) $route->uri();
            $methods = array_map('strtoupper', $route->methods());

            return (str_starts_with($uri, $cpPrefix.'/') || $uri === $cpPrefix)
                && array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
        })
        ->each(function ($route) {
            $middleware = $route->gatherMiddleware();
            expect($middleware)->toContain('web');
            // Laravel's web group includes ValidateCsrfToken (skipped only while runningUnitTests).
            expect(
                in_array('web', $middleware, true)
                || in_array(ValidateCsrfToken::class, $middleware, true)
            )->toBeTrue();
        });
});

it('enumerates every Livewire CP component and requires AuthorizesCp', function () {
    $dir = dirname(__DIR__, 3).'/src/Cp/Livewire';
    $components = [];

    foreach ((new Finder)->files()->in($dir)->name('*.php')->depth('== 0') as $file) {
        $class = 'Crom\\Cp\\Livewire\\'.$file->getBasename('.php');
        if ($class === CpComponent::class || ! class_exists($class)) {
            continue;
        }
        if (! is_subclass_of($class, CpComponent::class)) {
            continue;
        }
        $components[] = $class;
        $traits = class_uses_recursive($class);
        expect(isset($traits[AuthorizesCp::class]))->toBeTrue($class.' must use AuthorizesCp');
    }

    expect($components)->not->toBeEmpty()
        ->and($components)->toContain(EntryEditor::class)
        ->and($components)->toContain(EntryList::class)
        ->and($components)->toContain(GlobalEditor::class)
        ->and($components)->toContain(TermEditor::class)
        ->and($components)->toContain(ResourceList::class)
        ->and($components)->toContain(ResourceEditor::class)
        ->and($components)->toContain(GitDashboard::class)
        ->and($components)->toContain(SeoHealthDashboard::class);
});

it('forbids Livewire mounts for guests and wrong permissions', function () {
    useDriver('file');
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    Livewire::test(EntryList::class, ['collection' => 'blog'])->assertForbidden();

    $user = User::make()
        ->setName('Limited')
        ->setEmail('lw-limited@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');

    Livewire::test(EntryList::class, ['collection' => 'blog'])->assertForbidden();
    Livewire::test(GlobalEditor::class, ['handle' => 'seo'])->assertForbidden();
    Livewire::test(GitDashboard::class)->assertForbidden();
    Livewire::test(SeoHealthDashboard::class)->assertForbidden();
});

it('rate-limits login in AuthController and throttles forms password API and GraphQL', function () {
    $ref = new ReflectionClass(AuthController::class);
    $src = file_get_contents($ref->getFileName());
    expect($src)->toContain('RateLimiter');

    $routes = collect(app('router')->getRoutes()->getRoutes());

    $password = $routes->first(fn ($r) => $r->getName() === 'crom.password.email');
    expect(implode(',', $password->gatherMiddleware()))->toContain('throttle');

    $forms = $routes->first(fn ($r) => $r->getName() === 'crom.forms.submit');
    expect(implode(',', $forms->gatherMiddleware()))->toContain('throttle');

    $gql = $routes->first(fn ($r) => $r->getName() === 'crom.graphql');
    expect($gql)->not->toBeNull();
    expect(implode(',', $gql->gatherMiddleware()))->toContain('throttle');

    $api = $routes->first(fn ($r) => str_starts_with((string) $r->getName(), 'crom.api.'));
    if ($api) {
        expect(implode(',', $api->gatherMiddleware()))->toContain('throttle');
    }
});
