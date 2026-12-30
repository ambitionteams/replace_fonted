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
        $middleware->prepend(\App\Http\Middleware\ForceHttps::class);
        $middleware->prepend(\App\Http\Middleware\CompressResponse::class); // outermost: gzips the final HTML / JSON
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class); // global: error pages and redirects to the login have them too
        // The JS currency switcher writes this cookie directly, so it must stay plain text.
        $middleware->encryptCookies(except: ['ah_currency']);
        $middleware->web(append: [\App\Http\Middleware\AuthenticateSession::class, ResolveCurrency::class, ApplyTheme::class, \App\Http\Middleware\BlockWhileImpersonating::class]);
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

        // A form field sent as a list (email[]=x, q[]=x) where the page expects text is a tampered request, not a server
        // error (security audit 2026-12-22; a TypeError inside a page arrives wrapped in a ViewException): answer "check the form" instead of a 500 page, on every form and list.
        $tamperedInput = fn (\Throwable $e, Request $request) => ($e instanceof \TypeError || $e->getPrevious() instanceof \TypeError || ($e instanceof \ErrorException && str_contains($e->getMessage(), 'Array to string')))
            && collect($request->query())->merge($request->post())
                // also the page opened after such a form: it shows what was typed (flashed) again
                ->merge($request->isMethod('GET') && $request->hasSession() ? $request->session()->getOldInput() : [])
                ->contains(fn ($v) => is_array($v));
        $exceptions->dontReportWhen(fn (\Throwable $e) => app()->bound('request') && $tamperedInput($e, request()));
        $exceptions->render(function (\Throwable $e, Request $request) use ($tamperedInput) {
            if (! $tamperedInput($e, $request)) {
                return null;
            }
            $message = 'Something in the form was not valid. Please check it and try again.';
            if ($request->expectsJson() || $request->is('api/*', 'mcp', 'mcp/*', 'domains/check')) {
                return response()->json(['message' => $message, 'errors' => ['input' => [$message]]], 422);
            }

            return $request->isMethod('GET')
                ? redirect()->to($request->url())->with('error', $message) // same page without the bad query string
                : back()->withInput(array_filter($request->except(['password', 'password_confirmation', 'current_password', 'code', 'epp_code', 'auth_code']), fn ($v) => ! is_array($v)))
                    ->withErrors(['input' => $message])->with('error', $message);
        });
    })->create();
