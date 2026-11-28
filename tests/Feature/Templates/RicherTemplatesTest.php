<?php

declare(strict_types=1);

use Crom\Content\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;

it('supports switch, case and default', function () {
    expect(trim(tpl("{{ switch status }}{{ case 'published' }}live{{ case 'draft' }}wip{{ default }}other{{ /switch }}", ['status' => 'draft'])))->toBe('wip')
        ->and(trim(tpl("{{ switch status }}{{ case 'published' }}live{{ default }}fallback{{ /switch }}", ['status' => 'archived'])))->toBe('fallback');
});

it('assigns variables with $name = expression', function () {
    expect(tpl('{{ $label = title | upper }}{{ label }}', ['title' => 'Hello']))->toBe('HELLO')
        ->and(tpl('{{ $n = 1 + 2 }}{{ n }}'))->toBe('3');
});

it('provides search stub, session, cache, dump and user tags', function () {
    config(['app.debug' => true]);
    Session::put('greeting', 'hi');

    expect(tpl('{{ search:results query="cms" }}{{ if no_results }}none:{{ query }}{{ /if }}{{ /search:results }}'))
        ->toBe('none:cms');

    expect(tpl('{{ session:greeting }}'))->toBe('hi');

    Cache::flush();
    $first = tpl('{{ cache key="frag" for="60" }}{{ title }}{{ /cache }}', ['title' => 'One']);
    $second = tpl('{{ cache key="frag" for="60" }}{{ title }}{{ /cache }}', ['title' => 'Two']);
    expect($first)->toBe('One')->and($second)->toBe('One');

    expect(tpl('{{ dump :var="title" }}', ['title' => 'X']))->toContain('crom-dump')->toContain('X');

    $user = User::make()->setId('u1')->setName('Ada')->setEmail('ada@example.com')->setSuper(true);
    Auth::guard('crom')->setUser($user);
    expect(tpl('{{ user:name }}'))->toBe('Ada')
        ->and(tpl('{{ user:email }}'))->toBe('ada@example.com')
        ->and(tpl('{{ user:current }}{{ name }} ({{ email }}){{ /user:current }}'))->toBe('Ada (ada@example.com)');
});

it('adds new modifiers for text, lists and numbers', function () {
    expect(tpl('{{ "hi" | append("!") }}'))->toBe('hi!')
        ->and(tpl('{{ "hi" | prepend("say ") }}'))->toBe('say hi')
        ->and(tpl('{{ "a,b,c" | split(",") | join("-") }}'))->toBe('a-b-c')
        ->and(tpl('{{ list | chunk(2) | count }}', ['list' => [1, 2, 3, 4]]))->toBe('2')
        ->and(tpl('{{ 12.345 | money(2, "$") }}'))->toBe('$12.35')
        ->and(tpl('{{ true | bool }}'))->toBe('1');
});

it('exposes query string values as get', function () {
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', ['title' => 'Home'], ['slug' => 'home', 'status' => 'published']);
    writeView('layout.crom.html', '<body>{{ template_content }}</body>');
    writeView('default.crom.html', 'q={{ get:q }}');

    $this->get('/home?q=crom')->assertOk()->assertSee('q=crom', false);
});

it('falls back to the package 404 template when the theme has none', function () {
    $this->get('/missing-page-xyz')->assertNotFound()->assertSee('Page not found');
});
