<?php

use App\Http\Controllers\McpController;
use App\Http\Controllers\McpOAuthController;
use App\Http\Middleware\AuthenticateMcp;
use Illuminate\Support\Facades\Route;

/*
 * Client MCP (owner 2026-12-18), on the stateless `api` middleware group: no session, no cookies, no CSRF. Auth is a
 * Bearer token (AuthenticateMcp). The OAuth consent screen itself is a normal signed-in web page (routes/web.php).
 */
Route::post('/mcp', [McpController::class, 'handle'])->middleware([AuthenticateMcp::class, 'throttle:120,1,mcp'])->name('mcp');
Route::match(['GET', 'DELETE'], '/mcp', [McpController::class, 'notAllowed'])->middleware('throttle:60,1,mcp.other');

Route::get('/.well-known/oauth-protected-resource', [McpOAuthController::class, 'protectedResource'])->middleware('throttle:60,1,mcp.meta')->name('mcp.oauth.resource');
Route::get('/.well-known/oauth-protected-resource/mcp', [McpOAuthController::class, 'protectedResource'])->middleware('throttle:60,1,mcp.meta');
Route::get('/.well-known/oauth-authorization-server', [McpOAuthController::class, 'authorizationServer'])->middleware('throttle:60,1,mcp.meta')->name('mcp.oauth.metadata');
Route::get('/.well-known/oauth-authorization-server/mcp', [McpOAuthController::class, 'authorizationServer'])->middleware('throttle:60,1,mcp.meta');
Route::post('/mcp/oauth/register', [McpOAuthController::class, 'register'])->middleware('throttle:10,60,mcp.oauth.register')->name('mcp.oauth.register');
Route::post('/mcp/oauth/token', [McpOAuthController::class, 'token'])->middleware('throttle:30,1,mcp.oauth.token')->name('mcp.oauth.token');
