<?php

declare(strict_types=1);

use Crom\Content\User;

it('redirects guests away from the CP', function () {
    $this->get(route('crom.dashboard'))->assertRedirect();
});

it('returns 403 when the user lacks the route permission', function () {
    useDriver('file');
    $user = User::make()
        ->setName('Limited')
        ->setEmail('limited@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');

    $forbidden = [
        route('crom.utilities.index'),
        route('crom.addons.index'),
        route('crom.backups.index'),
        route('crom.health'),
        route('crom.import.index'),
        route('crom.git'),
        route('crom.seo-health'),
        route('crom.users.index'),
    ];

    foreach ($forbidden as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('allows a super user on tools routes and sends security headers', function () {
    useDriver('file');
    loginToCp();

    $response = $this->get(route('crom.dashboard'));
    $response->assertOk()
        ->assertHeader('X-Frame-Options')
        ->assertHeader('X-Content-Type-Options')
        ->assertHeader('Referrer-Policy');

    foreach ([
        route('crom.utilities.index'),
        route('crom.addons.index'),
        route('crom.backups.index'),
        route('crom.health'),
        route('crom.import.index'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

it('puts every CP route behind web, auth, and security headers middleware', function () {
    $cpPrefix = trim((string) config('crom.cp.route', 'crom'), '/');
    $guest = [
        'crom.dist', 'crom.addon.asset', 'crom.login', 'crom.login.attempt',
        'crom.password.request', 'crom.password.email', 'crom.password.reset', 'crom.password.update',
    ];

    collect(app('router')->getRoutes()->getRoutes())
        ->filter(function ($route) use ($cpPrefix) {
            $name = (string) $route->getName();
            $uri = (string) $route->uri();

            return str_starts_with($name, 'crom.')
                && (str_starts_with($uri, $cpPrefix.'/') || $uri === $cpPrefix);
        })
        ->each(function ($route) use ($guest) {
            $middleware = $route->gatherMiddleware();
            expect($middleware)->toContain('web');
            expect($middleware)->toContain('crom.security');

            if (! in_array($route->getName(), $guest, true)) {
                expect($middleware)->toContain('crom.auth');
            }
        });
});

it('requires an API token for REST and GraphQL when enabled', function () {
    useDriver('file');
    config([
        'crom.api.enabled' => true,
        'crom.api.resources.collections' => true,
        'crom.api.resources.sites' => true,
        'crom.api.public.collections' => false,
        'crom.api.public.sites' => false,
        'crom.graphql.enabled' => true,
    ]);

    $api = trim((string) config('crom.api.route', 'api/crom'), '/');
    $this->getJson('/'.$api.'/collections')->assertUnauthorized();

    $gql = trim((string) config('crom.graphql.route', 'graphql'), '/');
    $response = $this->postJson('/'.$gql, ['query' => '{ sites { handle } }']);
    $response->assertOk();
    expect($response->json('errors.0.message'))->toContain('token');
});
