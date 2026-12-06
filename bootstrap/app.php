<?php

use App\Http\Middleware\ApplyTheme;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\ResolveCurrency;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The JS currency switcher writes this cookie directly, so it must stay plain text.
        $middleware->encryptCookies(except: ['ah_currency']);
        $middleware->web(append: [ResolveCurrency::class, ApplyTheme::class]);
        $middleware->alias(['staff' => EnsureStaff::class, 'email.code' => \App\Http\Middleware\EnsureEmailVerified::class]);
        // Payment gateways post webhooks without a session; WebhookController verifies their signatures instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('domains/check') || $request->expectsJson(),
        );
    })->create();
