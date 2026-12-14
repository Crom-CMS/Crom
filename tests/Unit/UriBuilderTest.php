<?php

declare(strict_types=1);

use Crom\Content\Collection;
use Crom\Routing\UriBuilder;

it('builds uris from route patterns', function (array $config, array $attributes, ?string $parentUri, ?string $expected) {
    $uri = (new UriBuilder)->build(Collection::make('test', $config), $attributes, $parentUri);

    expect($uri)->toBe($expected);
})->with([
    'slug' => [['route' => '/blog/{slug}'], ['slug' => 'hello'], null, '/blog/hello'],
    'dated' => [['route' => '/news/{year}/{month}/{slug}'], ['slug' => 'x', 'date' => '2026-11-24'], null, '/news/2026/11/x'],
    'no route' => [[], ['slug' => 'x'], null, null],
    'root page' => [['route' => '/{parent_uri}/{slug}', 'structured' => true], ['slug' => 'about'], null, '/about'],
    'child page' => [['route' => '/{parent_uri}/{slug}', 'structured' => true], ['slug' => 'team', 'parent' => 'p'], '/about', '/about/team'],
    'home' => [['route' => '/{parent_uri}/{slug}', 'structured' => true], ['slug' => 'home'], null, '/'],
    'child of home' => [['route' => '/{parent_uri}/{slug}', 'structured' => true], ['slug' => 'x', 'parent' => 'h'], '/', '/x'],
    'chosen homepage' => [['route' => '/{parent_uri}/{slug}', 'structured' => true, 'root' => true, 'home' => ['default' => 'about']], ['id' => 'about', 'slug' => 'about', 'site' => 'default'], null, '/'],
    'slug home yields when another page is chosen' => [['route' => '/{parent_uri}/{slug}', 'structured' => true, 'root' => true, 'home' => ['default' => 'about']], ['id' => 'home', 'slug' => 'home', 'site' => 'default'], null, '/home'],
    'data field' => [['route' => '/{category}/{slug}'], ['slug' => 'x', 'data' => ['category' => 'tech']], null, '/tech/x'],
]);
