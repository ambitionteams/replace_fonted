<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

/*
| ZERO BROKEN LINKS: every link in the header, footer and pages must point to a
| named route below (use route('name'), never a hardcoded path). RouteAuditTest
| crawls every internal link from "/" and must pass before every commit.
*/

// Home
Route::view('/', 'home')->name('home');

// Hosting products. One data-driven template per pricing group (copy: config/ambition.php > products).
foreach (config('ambition_pricing.groups') as $group => $meta) {
    if ($group === 'ai') {
        continue; // bespoke page below
    }
    Route::get($meta['path'], [ProductController::class, 'show'])->defaults('group', $group)->name("products.{$group}");
}
Route::view('/ai-hosting', 'pages.ai-hosting')->name('hosting.ai');

// Domains (native availability, no WHMCS)
Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
Route::get('/domains/check', [DomainController::class, 'check'])->middleware('throttle:30,1')->name('domains.check');

// Company, support & legal
Route::view('/about', 'pages.about')->name('about');
Route::view('/contact', 'pages.contact')->name('contact');
Route::view('/status', 'pages.status')->name('status');
Route::view('/terms', 'legal.terms')->name('legal.terms');
Route::view('/privacy', 'legal.privacy')->name('legal.privacy');
Route::view('/refund-policy', 'legal.refund')->name('legal.refund');
Route::view('/acceptable-use', 'legal.aup')->name('legal.aup');

// Currency (no-JS fallback; JS switcher updates in place)
Route::get('/currency/{code}', CurrencyController::class)->where('code', '[A-Za-z]{3}')->name('currency.switch');

// Cart (native; checkout arrives in Phase 4)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::delete('/cart/{id}', [CartController::class, 'remove'])->name('cart.remove');

// Client area
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});
Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard.index')->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
