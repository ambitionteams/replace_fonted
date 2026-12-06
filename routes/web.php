<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\SeoController;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Route;

/*
| ZERO BROKEN LINKS: every link in the header, footer and pages must point to a
| named route below (use route('name') or PricingService::groupUrl(), never a hardcoded path).
| RouteAuditTest crawls every internal link from "/" and must pass before every commit.
*/

// Home
Route::view('/', 'home')->name('home');

// Hosting products: one dedicated page each. Group → route mapping lives in config/ambition_pricing.php.
Route::view('/hosting/shared', 'hosting.shared')->name('hosting.shared');
Route::view('/hosting/wordpress', 'hosting.wordpress')->name('hosting.wordpress');
Route::view('/hosting/vps', 'hosting.vps')->name('hosting.vps');            // VPS + managed cloud (#cloud)
Route::view('/hosting/reseller', 'hosting.reseller')->name('hosting.reseller');
Route::view('/ai-hosting', 'pages.ai-hosting')->name('hosting.ai');
Route::view('/email', 'products.email')->name('email');
Route::view('/ssl', 'products.ssl')->name('ssl');

// Old Phase 2 URLs → permanent redirects to the new pages (keeps shared links and search rankings).
foreach (config('ambition_pricing.groups') as $group => $meta) {
    if (! empty($meta['legacy_path'])) {
        Route::get($meta['legacy_path'], fn (PricingService $pricing) => redirect($pricing->groupUrl($group), 301))
            ->name("legacy.{$group}");
    }
}

// Domains (native availability + transfers, no WHMCS)
Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
Route::view('/domains/transfer', 'pages.domain-transfer')->name('domains.transfer');
Route::get('/domains/check', [DomainController::class, 'check'])->middleware('throttle:30,1')->name('domains.check');

// Company, support & legal
Route::view('/about', 'pages.about')->name('about');
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');
Route::view('/status', 'pages.status')->name('status');
Route::view('/terms', 'legal.terms')->name('legal.terms');
Route::view('/privacy', 'legal.privacy')->name('legal.privacy');
Route::view('/refund-policy', 'legal.refund')->name('legal.refund');
Route::view('/acceptable-use', 'legal.aup')->name('legal.aup');

// SEO
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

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
