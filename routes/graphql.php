<?php

declare(strict_types=1);

use Crom\Api\Middleware\AuthenticateApiToken;
use Crom\GraphQL\GraphQlController;
use Crom\GraphQL\Middleware\EnsureGraphQlEnabled;
use Illuminate\Support\Facades\Route;

$prefix = trim((string) config('crom.graphql.route', 'graphql'), '/');

Route::match(['GET', 'POST'], $prefix, GraphQlController::class)
    ->middleware([
        EnsureGraphQlEnabled::class,
        'throttle:crom-api',
        AuthenticateApiToken::class,
    ])
    ->name('crom.graphql');

Route::options($prefix, fn () => response('', 204))
    ->middleware([EnsureGraphQlEnabled::class])
    ->name('crom.graphql.options');
