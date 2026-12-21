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
        // Client MCP for AI assistants (stateless api group: Bearer token, no session / CSRF).
        then: fn () => \Illuminate\Support\Facades\Route::middleware(['api', \App\Http\Middleware\SecurityHeaders::class])->group(base_path('routes/mcp.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\CompressResponse::class); // outermost: gzips the final HTML / JSON
        // The JS currency switcher writes this cookie directly, so it must stay plain text.
        $middleware->encryptCookies(except: ['ah_currency']);
        $middleware->web(append: [ResolveCurrency::class, ApplyTheme::class, \App\Http\Middleware\SecurityHeaders::class, \App\Http\Middleware\BlockWhileImpersonating::class]);
        $middleware->alias(['staff' => EnsureStaff::class, 'email.code' => \App\Http\Middleware\EnsureEmailVerified::class]);
        // Payment gateways post webhooks without a session; WebhookController verifies their signatures instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        // Signed-out visitors of the admin area go to the staff login; everyone else to the client login.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is(config('admin.path'), config('admin.path').'/*')
            ? route('admin.login') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('mcp', 'mcp/oauth/register', 'mcp/oauth/token', '.well-known/*') || $request->is('domains/check') || $request->expectsJson(),
        );
    })->create();
