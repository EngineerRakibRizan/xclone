<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureNetworkAdmin;
use App\Http\Middleware\EnsureOperator;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\SetNetwork;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'network' => SetNetwork::class,
            'network.admin' => EnsureNetworkAdmin::class,
            'network.operator' => EnsureOperator::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);

        // The network must be known before the sign-in token is checked, so
        // a token from another network is not recognised at all.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: SetNetwork::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
