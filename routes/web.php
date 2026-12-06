<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DomainController;
use Illuminate\Support\Facades\Route;

/*
| ZERO BROKEN LINKS: every link in the header, footer and pages must point to a
| named route below (use route('name'), never a hardcoded path). Run
| `php artisan route:list` and the RouteAuditTest before every commit.
*/

// Public pages
Route::view('/', 'pages.home')->name('home');
Route::view('/ai-hosting', 'pages.ai-hosting')->name('hosting.ai');

// Currency (no-JS fallback; JS switcher updates in place)
Route::get('/currency/{code}', CurrencyController::class)->where('code', '[A-Za-z]{3}')->name('currency.switch');

// Domains (native availability, no WHMCS)
Route::get('/domains/check', [DomainController::class, 'check'])->middleware('throttle:30,1')->name('domains.check');

// Cart (native; checkout arrives in Phase 4)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::delete('/cart/{id}', [CartController::class, 'remove'])->name('cart.remove');
