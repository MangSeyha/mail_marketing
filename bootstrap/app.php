<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Public endpoints that are posted to from outside the app
        // (embedded signup forms, one-click unsubscribe, ESP webhooks).
        $middleware->validateCsrfTokens(except: [
            'subscribe/*',
            'u/*',
            'webhooks/*',
        ]);

        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
