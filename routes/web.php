<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Client;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\OldClientAddressController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\WebhookController;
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
Route::view('/hosting/unlimited', 'hosting.unlimited')->name('hosting.unlimited');
Route::view('/hosting/premium', 'hosting.shared')->name('hosting.shared');            // "Premium Hosting"
Route::view('/hosting/cloud', 'hosting.cloud')->name('hosting.cloud');
Route::view('/hosting/wordpress', 'hosting.wordpress')->name('hosting.wordpress');
Route::view('/hosting/vps', 'hosting.vps')->name('hosting.vps');            // self-managed VPS plans
Route::view('/hosting/managed-vps', 'hosting.managed-vps')->name('hosting.managed-vps');
// AI Hosting is retired (owner, 2026-12-12): the old URL 301s to the AI Agent VPS page.
Route::get('/ai-hosting', fn () => redirect()->route('hosting.agent', [], 301))->name('legacy.ai-hosting');
Route::get('/agent-hosting', fn () => redirect()->route('hosting.agent', [], 301))->name('legacy.agent-hosting'); // live ambitionhost.in URL (owner 2026-12-18: page now /ai-vps)
Route::view('/ai-vps', 'hosting.agent-vps')->name('hosting.agent'); // AI Agent VPS (nav: AI VPS)
Route::view('/windows-rdp', 'hosting.rdp')->name('hosting.rdp'); // owner 2027-01-01
Route::view('/residential-vps', 'hosting.residential')->name('hosting.residential'); // owner 2027-01-01
Route::view('/super-intelligence', 'pages.super-intelligence')->name('super-intelligence'); // coming soon (nav, next to Email; owner 2026-12-31)
Route::view('/hosting/agency', 'hosting.agency')->name('hosting.agency'); // Agency hosting (owner, 2026-12-10; was retired, now sold again)
// Addresses follow the page names (owner 2026-12-26); the earlier ones 301 (ambition.live_redirects, legacy_path).
Route::view('/business-email', 'products.email')->name('email');
Route::view('/business-gmail', 'products.workspace')->name('email.workspace');
Route::view('/offers', 'pages.offers')->name('offers');
Route::view('/sales', 'pages.sales')->name('sales');

// Old Phase 2 URLs → permanent redirects to the new pages (keeps shared links and search rankings).
foreach (config('ambition_pricing.groups') as $group => $meta) {
    if (! empty($meta['legacy_path'])) {
        Route::get($meta['legacy_path'], fn (PricingService $pricing) => redirect($pricing->groupUrl($group), 301))
            ->name("legacy.{$group}");
    }
}

// URLs of the live WHMCS-era site (ambitionhost.in/*.php) → 301 to the matching page here (config: ambition.live_redirects).
foreach (config('ambition.live_redirects') as $i => [$path, $route]) {
    Route::get($path, fn () => redirect()->route($route, [], 301))->name("legacy.live.{$i}");
}
// The old client area under /user/ (ambition.old_client_pages); the catch-all stays last.
Route::get('/user/viewinvoice.php', [OldClientAddressController::class, 'invoice'])->middleware('auth')->name('legacy.user.invoice');
Route::get('/user/{page?}', [OldClientAddressController::class, 'page'])->where('page', '.*')->name('legacy.user');

// Domains (native availability + transfers, no WHMCS)
Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
Route::get('/domains/pricing', [DomainController::class, 'pricing'])->name('domains.pricing');
Route::view('/domains/transfer', 'pages.domain-transfer')->name('domains.transfer');
Route::get('/domains/check', [DomainController::class, 'check'])->middleware('throttle:30,1,domains.check')->name('domains.check');

// Company, support & legal
Route::view('/about', 'pages.about')->name('about');
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::get('/docs', [\App\Http\Controllers\DocsController::class, 'index'])->name('docs');
Route::get('/docs/{slug}', [\App\Http\Controllers\DocsController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('docs.show');
// MCP pages (owner 2026-12-18): landing + one guide per AI app, each its own route so it is in the sitemap.
Route::get('/mcp-server', [\App\Http\Controllers\McpPageController::class, 'index'])->name('mcp.page');
foreach (array_keys(config('mcp_guides.guides', [])) as $mcpGuide) {
    Route::get('/mcp-server/'.$mcpGuide, [\App\Http\Controllers\McpPageController::class, 'guide'])->defaults('slug', $mcpGuide)->name('mcp.guide.'.$mcpGuide);
}
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1,contact.store')->name('contact.store');
Route::post('/windows-rdp/linux', [ContactController::class, 'linuxRdp'])->middleware('throttle:5,1,rdp.linux')->name('rdp.linux'); // Linux request on the RDP page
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

// Cart (native; prices recalculated on every view)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/promo', [CartController::class, 'applyPromo'])->middleware('throttle:10,1,cart.promo')->name('cart.promo');
Route::delete('/cart/promo', [CartController::class, 'removePromo'])->name('cart.promo.remove');
Route::post('/cart/{id}/cycle', [CartController::class, 'cycle'])->name('cart.cycle');
Route::post('/cart/{id}/years', [CartController::class, 'years'])->name('cart.years');
Route::post('/cart/{id}/quantity', [CartController::class, 'quantity'])->name('cart.quantity');
Route::delete('/cart/{id}', [CartController::class, 'remove'])->name('cart.remove');

// Accounts
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1,login.store')->name('login.store');
    Route::get('/login/two-factor', [LoginController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/login/two-factor', [LoginController::class, 'verify'])->middleware('throttle:6,1,two-factor.verify')->name('two-factor.verify');
    Route::post('/login/two-factor/resend', [LoginController::class, 'resend'])->middleware('throttle:5,10,two-factor.resend')->name('two-factor.resend');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1,register.store')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1,password.email')->name('password.email');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1,password.update')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/back-to-admin', [LoginController::class, 'backToAdmin'])->name('impersonation.stop');

    // 6-digit email code (sent at sign-up), required before checkout by the `email.code` middleware
    Route::get('/verify-email', [EmailVerificationController::class, 'show'])->name('verify-email');
    Route::post('/verify-email', [EmailVerificationController::class, 'verify'])->middleware('throttle:10,1,verify-email.check')->name('verify-email.check');
    Route::post('/verify-email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:5,10,verify-email.resend')->name('verify-email.resend');

    // Checkout: billing address -> review with GST -> order + invoice -> gateway
    Route::middleware('email.code')->group(function () {
        Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('/checkout/address', [CheckoutController::class, 'saveAddress'])->name('checkout.address');
        Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1,checkout.store')->name('checkout.store');
    });

    // Client area
    // Client area: only after the 6-digit email code is confirmed (owner, 2026-12-12).
    // MCP OAuth consent (owner 2026-12-18): a signed-in client allows an AI app to read the account.
    Route::middleware('email.code')->group(function () {
        Route::get('/mcp/oauth/authorize', [\App\Http\Controllers\McpOAuthController::class, 'authorize'])->middleware('throttle:30,1,mcp.oauth.authorize')->name('mcp.oauth.authorize');
        Route::post('/mcp/oauth/authorize', [\App\Http\Controllers\McpOAuthController::class, 'decide'])->middleware('throttle:30,1,mcp.oauth.decide')->name('mcp.oauth.decide');
    });

    Route::middleware('email.code')->prefix('dashboard')->name('dashboard.')->group(function () {
        Route::get('/ai-access', [Client\McpAccessController::class, 'index'])->name('mcp');
        Route::post('/ai-access', [Client\McpAccessController::class, 'store'])->middleware('throttle:10,10,dashboard.mcp.store')->name('mcp.store');
        Route::delete('/ai-access/{token}', [Client\McpAccessController::class, 'destroy'])->whereNumber('token')->name('mcp.destroy');
        Route::get('/services', [Client\ServiceController::class, 'index'])->name('services');
        Route::get('/services/{service}', [Client\ServiceController::class, 'show'])->name('services.show');
        Route::post('/services/{service}/renew', [Client\ServiceController::class, 'renew'])->name('services.renew');
        Route::post('/services/{service}/upgrade', [Client\ServiceController::class, 'upgrade'])->name('services.upgrade');
        Route::post('/services/{service}/downgrade', [Client\ServiceController::class, 'downgrade'])->name('services.downgrade');
        Route::post('/services/{service}/sso', [Client\ServiceController::class, 'sso'])->middleware('throttle:10,1,services.sso')->name('services.sso');
        Route::post('/services/{service}/panel-password', [Client\ServiceController::class, 'panelPassword'])->middleware('throttle:5,10,services.panel-password')->name('services.panel-password');
        // The login page exists only as a POST answer: opening its address again goes back to the service.
        Route::get('/services/{service}/panel-login', fn (string $service) => redirect()->route('dashboard.services.show', $service))->name('services.panel-login.back');
        Route::post('/services/{service}/panel-login', [Client\ServiceController::class, 'panelLogin'])->middleware('throttle:10,1,services.panel-login')->name('services.panel-login');
        Route::post('/services/{service}/email-admin', [Client\ServiceController::class, 'emailAdmin'])->middleware('throttle:10,1,services.email-admin')->name('services.email-admin');
        Route::post('/services/{service}/email-password', [Client\ServiceController::class, 'emailPassword'])->middleware('throttle:10,1,services.email-password')->name('services.email-password');
        Route::post('/services/{service}/server-password', [Client\ServiceController::class, 'serverPassword'])->middleware('throttle:10,1,services.server-password')->name('services.server-password');

        Route::get('/domains', [Client\DomainController::class, 'index'])->name('domains');
        Route::get('/domains/{domain}', [Client\DomainController::class, 'show'])->name('domains.show');
        Route::put('/domains/{domain}/nameservers', [Client\DomainController::class, 'nameservers'])->name('domains.nameservers');
        Route::put('/domains/{domain}/lock', [Client\DomainController::class, 'lock'])->middleware('throttle:10,1,domains.lock')->name('domains.lock');
        Route::post('/domains/{domain}/dns', [Client\DomainController::class, 'storeDns'])->middleware('throttle:30,1,domains.dns.store')->name('domains.dns.store');
        Route::put('/domains/{domain}/dns/{record}', [Client\DomainController::class, 'updateDns'])->middleware('throttle:30,1,domains.dns.update')->name('domains.dns.update');
        Route::get('/domains/{domain}/dns/export', [Client\DomainController::class, 'exportDns'])->name('domains.dns.export');
        Route::post('/domains/{domain}/dns/enable', [Client\DomainController::class, 'enableDns'])->middleware('throttle:5,1,domains.dns.enable')->name('domains.dns.enable');
        Route::delete('/domains/{domain}/dns/{record}', [Client\DomainController::class, 'destroyDns'])->middleware('throttle:30,1,domains.dns.destroy')->name('domains.dns.destroy');
        Route::post('/domains/{domain}/epp', [Client\DomainController::class, 'epp'])->middleware('throttle:5,1,domains.epp')->name('domains.epp');
        Route::get('/domains/{domain}/renew', [Client\DomainController::class, 'renewForm'])->name('domains.renew.form');
        Route::post('/domains/{domain}/renew', [Client\DomainController::class, 'renew'])->name('domains.renew');

        Route::get('/wallet', [Client\WalletController::class, 'index'])->name('wallet');
        // USDT on BEP20 / TRC20, confirmed from the public chain (owner 2026-12-25)
        Route::post('/usdt', [Client\UsdtController::class, 'store'])->middleware('throttle:10,1,dashboard.usdt.store')->name('usdt.store');
        Route::get('/usdt/{payment}', [Client\UsdtController::class, 'show'])->whereNumber('payment')->name('usdt.show');
        Route::get('/usdt/{payment}/status', [Client\UsdtController::class, 'status'])->whereNumber('payment')->middleware('throttle:30,1,dashboard.usdt.status')->name('usdt.status');
        Route::post('/usdt/{payment}/transaction', [Client\UsdtController::class, 'claim'])->whereNumber('payment')->middleware('throttle:6,1,dashboard.usdt.claim')->name('usdt.claim');
        Route::get('/search', Client\SearchController::class)->middleware('throttle:30,1,dashboard.search')->name('search');
        Route::view('/order', 'dashboard.order')->name('order');

        Route::get('/vps', [Client\VpsController::class, 'index'])->name('vps');
        Route::get('/vps/{service}', [Client\VpsController::class, 'show'])->name('vps.show');
        Route::get('/vps/{service}/status', [Client\VpsController::class, 'status'])->middleware('throttle:30,1,dashboard.vps.status')->name('vps.status');
        Route::post('/vps/{service}/power', [Client\VpsController::class, 'power'])->middleware('throttle:10,1,dashboard.vps.power')->name('vps.power');
        Route::post('/vps/{service}/reinstall', [Client\VpsController::class, 'reinstall'])->middleware('throttle:3,10,dashboard.vps.reinstall')->name('vps.reinstall');
        Route::post('/vps/{service}/password', [Client\VpsController::class, 'password'])->middleware('throttle:3,10,dashboard.vps.password')->name('vps.password');
        Route::post('/vps/{service}/console', [Client\VpsController::class, 'console'])->middleware('throttle:10,1,dashboard.vps.console')->name('vps.console');
        // A VPS handed over with its root login (owner 2026-12-14): control panel over SSH.
        Route::get('/servers/{service}', [Client\ServerController::class, 'show'])->name('servers.show');
        Route::get('/servers/{service}/status', [Client\ServerController::class, 'status'])->middleware('throttle:30,1,dashboard.servers.status')->name('servers.status');
        Route::post('/servers/{service}/reveal', [Client\ServerController::class, 'reveal'])->middleware('throttle:10,1,dashboard.servers.reveal')->name('servers.reveal');
        Route::post('/servers/{service}/reboot', [Client\ServerController::class, 'reboot'])->middleware('throttle:5,10,dashboard.servers.reboot')->name('servers.reboot');
        Route::post('/servers/{service}/password', [Client\ServerController::class, 'password'])->middleware('throttle:3,10,dashboard.servers.password')->name('servers.password');
        Route::post('/servers/{service}/saved-password', [Client\ServerController::class, 'savePassword'])->middleware('throttle:5,10,dashboard.servers.saved-password')->name('servers.saved-password');
        Route::post('/servers/{service}/terminal', [Client\ServerController::class, 'terminal'])->middleware('throttle:30,1,dashboard.servers.terminal')->name('servers.terminal');
        Route::post('/servers/{service}/force-restart', [Client\ServerController::class, 'forceRestart'])->middleware('throttle:3,60,dashboard.servers.force-restart')->name('servers.force-restart');
        Route::post('/ssh-keys', [Client\SshKeyController::class, 'store'])->middleware('throttle:10,1,dashboard.ssh-keys.store')->name('ssh-keys.store');
        Route::delete('/ssh-keys/{key}', [Client\SshKeyController::class, 'destroy'])->name('ssh-keys.destroy');

        Route::get('/invoices', [Client\InvoiceController::class, 'index'])->name('invoices');
        Route::post('/invoices/pay-all', [Client\InvoiceController::class, 'payAll'])->middleware('throttle:10,1,dashboard.invoices.pay-all')->name('invoices.pay-all');
        Route::get('/invoices/{invoice}', [Client\InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [Client\InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('/invoices/{invoice}/credit-notes/{creditNote}/pdf', [Client\InvoiceController::class, 'creditNotePdf'])->name('invoices.credit-note.pdf');

        Route::get('/quotes', [Client\QuoteController::class, 'index'])->name('quotes');
        Route::get('/quotes/{quote}', [Client\QuoteController::class, 'show'])->name('quotes.show');
        Route::post('/quotes/{quote}/accept', [Client\QuoteController::class, 'accept'])->name('quotes.accept');
        Route::post('/quotes/{quote}/decline', [Client\QuoteController::class, 'decline'])->name('quotes.decline');

        Route::get('/tickets', [Client\TicketController::class, 'index'])->name('tickets');
        Route::get('/tickets/new', [Client\TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [Client\TicketController::class, 'store'])->middleware('throttle:10,1,tickets.store')->name('tickets.store');
        Route::get('/tickets/{ticket}', [Client\TicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/reply', [Client\TicketController::class, 'reply'])->middleware('throttle:20,1,tickets.reply')->name('tickets.reply');
        Route::post('/tickets/{ticket}/close', [Client\TicketController::class, 'close'])->name('tickets.close');
        Route::get('/tickets/{ticket}/attachments/{attachment}', [Client\TicketController::class, 'attachment'])->name('tickets.attachment');

        Route::get('/account', [Client\AccountController::class, 'edit'])->name('account');
        Route::put('/account', [Client\AccountController::class, 'update'])->name('account.update');
        Route::put('/account/password', [Client\AccountController::class, 'password'])->name('account.password');
        Route::post('/account/support-pin', [Client\AccountController::class, 'regeneratePin'])->middleware('throttle:3,10,dashboard.account.pin')->name('account.pin');

        Route::get('/security', [Client\SecurityController::class, 'show'])->name('security');
        Route::post('/security/two-factor', [Client\SecurityController::class, 'start'])->name('security.start');
        Route::post('/security/two-factor/confirm', [Client\SecurityController::class, 'confirm'])->middleware('throttle:10,1,security.confirm')->name('security.confirm');
        Route::post('/security/two-factor/recovery-codes', [Client\SecurityController::class, 'recovery'])->middleware('throttle:5,1,security.recovery')->name('security.recovery');
        Route::delete('/security/two-factor', [Client\SecurityController::class, 'disable'])->middleware('throttle:5,1,security.disable')->name('security.disable');
        Route::put('/security/email-code', [Client\SecurityController::class, 'emailCode'])->middleware('throttle:10,1,security.email')->name('security.email');
        // Transfers: move a service / domain to another registered AmbitionHost account (code emailed to the recipient, logged for good).
        // Transfers: move a service / domain to another registered account (owner code, recipient accepts, logged for good).
        Route::get('/transfers', [Client\TransferController::class, 'index'])->name('transfers');
        Route::post('/transfers/lookup', [Client\TransferController::class, 'lookup'])->middleware('throttle:30,1,dashboard.transfers.lookup')->name('transfers.lookup');
        Route::post('/transfers', [Client\TransferController::class, 'store'])->middleware('throttle:10,10,dashboard.transfers.store')->name('transfers.store');
        Route::post('/transfers/confirm', [Client\TransferController::class, 'confirm'])->middleware('throttle:10,1,dashboard.transfers.confirm')->name('transfers.confirm');
        Route::post('/transfers/resend', [Client\TransferController::class, 'resend'])->middleware('throttle:5,10,dashboard.transfers.resend')->name('transfers.resend');
        Route::post('/transfers/discard', [Client\TransferController::class, 'discard'])->name('transfers.discard');
        Route::post('/transfers/{transfer}/accept', [Client\TransferController::class, 'accept'])->whereNumber('transfer')->middleware('throttle:10,1,dashboard.transfers.accept')->name('transfers.accept');
        Route::post('/transfers/{transfer}/decline', [Client\TransferController::class, 'decline'])->whereNumber('transfer')->name('transfers.decline');
        Route::post('/transfers/{transfer}/cancel', [Client\TransferController::class, 'cancel'])->whereNumber('transfer')->name('transfers.cancel');
    });
    Route::get('/dashboard', Client\DashboardController::class)->middleware('email.code')->name('dashboard');

    // Paying an invoice (gateway start + return URLs)
    Route::post('/dashboard/invoices/{invoice}/pay', [Client\InvoiceController::class, 'pay'])->middleware('throttle:10,1,invoices.pay')->name('invoices.pay');
    Route::post('/dashboard/invoices/{invoice}/razorpay', [Client\InvoiceController::class, 'razorpayCallback'])->name('invoices.razorpay.callback');
    Route::get('/dashboard/invoices/{invoice}/stripe', [Client\InvoiceController::class, 'stripeReturn'])->name('invoices.stripe.return');
    Route::get('/dashboard/invoices/{invoice}/dodo', [Client\InvoiceController::class, 'dodoReturn'])->name('invoices.dodo.return');
    Route::post('/dashboard/invoices/{invoice}/test-payment', [Client\InvoiceController::class, 'testComplete'])->name('invoices.test.complete');
});

// Admin control center: staff roles only (EnsureStaff: clients get 404, staff need two-factor sign-in).
// Staff sign-in, on the admin path (changeable at /{path}/settings; config admin.path, saved in site_settings).
Route::prefix(config('admin.path'))->name('admin.')->group(function () {
    Route::get('/login', [LoginController::class, 'adminShow'])->name('login');
    Route::post('/login', [LoginController::class, 'adminStore'])->middleware('throttle:8,1,admin.login.store')->name('login.store');
});

Route::middleware(['auth', 'staff'])->prefix(config('admin.path'))->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    // Living style guide of the UI kit (resources/views/components/ui, notes/UI-KIT.md): any staff member.
    Route::view('/ui', 'admin.ui')->name('ui');
    // Own profile (any staff member): name, and the login email (password + code sent to the new address, audited).
    Route::get('/profile', [Admin\ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [Admin\ProfileController::class, 'update'])->middleware('throttle:20,1,admin.profile.update')->name('profile.update');
    Route::post('/profile/email', [Admin\ProfileController::class, 'requestEmail'])->middleware('throttle:5,10,admin.profile.email')->name('profile.email');
    Route::post('/profile/email/confirm', [Admin\ProfileController::class, 'confirmEmail'])->middleware('throttle:10,10,admin.profile.email.confirm')->name('profile.email.confirm');
    Route::delete('/profile/email', [Admin\ProfileController::class, 'cancelEmail'])->name('profile.email.cancel');
    // Own password + two-step sign-in, inside the admin (owner 2026-12-16; same actions as the client area's Security page).
    Route::get('/security', [Client\SecurityController::class, 'show'])->name('security');
    Route::put('/security/password', [Client\SecurityController::class, 'password'])->middleware('throttle:10,1,admin.security.password')->name('security.password');
    Route::put('/security/email-code', [Client\SecurityController::class, 'emailCode'])->middleware('throttle:10,1,admin.security.email')->name('security.email');
    Route::post('/security/two-factor', [Client\SecurityController::class, 'start'])->name('security.start');
    Route::post('/security/two-factor/confirm', [Client\SecurityController::class, 'confirm'])->middleware('throttle:10,1,admin.security.confirm')->name('security.confirm');
    Route::post('/security/two-factor/recovery-codes', [Client\SecurityController::class, 'recovery'])->middleware('throttle:5,1,admin.security.recovery')->name('security.recovery');
    Route::delete('/security/two-factor', [Client\SecurityController::class, 'disable'])->middleware('throttle:5,1,admin.security.disable')->name('security.disable');
    // Plan-wise sales + status report and its CSV (config/permissions.php: reports.view).
    Route::get('/reports/sales', [Admin\ReportController::class, 'sales'])->name('reports.sales');
    Route::get('/reports/sales.csv', [Admin\ReportController::class, 'export'])->middleware('throttle:20,1,admin.reports.sales.export')->name('reports.sales.export');
    // GST computation for the accountant, one month at a time (owner 2027-01-02)
    Route::get('/reports/gst', [Admin\GstSheetController::class, 'show'])->name('reports.gst');
    Route::get('/reports/gst/download', [Admin\GstSheetController::class, 'download'])->middleware('throttle:20,1,admin.reports.gst.download')->name('reports.gst.download');
    Route::put('/reports/gst/client-code', [Admin\GstSheetController::class, 'code'])->name('reports.gst.code');
    // SaluteHost reports (administrators only, read-only database of the owner's other site)
    Route::get('/salutehost', [Admin\SaluteHostController::class, 'index'])->name('salutehost');
    Route::put('/salutehost/connection', [Admin\SaluteHostController::class, 'connection'])->middleware('throttle:10,1,admin.salutehost.connection')->name('salutehost.connection');
    Route::delete('/salutehost/connection', [Admin\SaluteHostController::class, 'forget'])->name('salutehost.forget');

    Route::middleware('staff:support,billing')->group(function () {
        Route::get('/clients', [Admin\ClientController::class, 'index'])->name('clients');
        Route::get('/clients/export', [Admin\ClientController::class, 'export'])->name('clients.export');
        Route::get('/clients/{user}', [Admin\ClientController::class, 'show'])->whereNumber('user')->name('clients.show');
        Route::get('/clients/{user}/log', [Admin\ActivityLogController::class, 'client'])->whereNumber('user')->name('clients.log');
        Route::post('/clients/{user}/emails/{emailLog}/resend', [Admin\ClientController::class, 'resendEmail'])->whereNumber(['user', 'emailLog'])->middleware('throttle:20,1,admin.clients.emails.resend')->name('clients.emails.resend');
        Route::post('/clients/verify-pin', [Admin\ClientController::class, 'pin'])->middleware('throttle:20,1,admin.clients.pin')->name('clients.pin');
    });
    // Win-back offer (owner 2026-12-15): one coupon for clients with nothing active + their list for the team.
    // Add a client by hand (owner 2026-12-16): sales / billing staff, then straight on to Add new order if they like.
    Route::get('/clients/create', [Admin\ClientController::class, 'create'])->name('clients.create');
    Route::post('/clients', [Admin\ClientController::class, 'store'])->middleware('throttle:20,1,admin.clients.store')->name('clients.store');
    Route::post('/clients/win-back', [Admin\ClientController::class, 'winBack'])->middleware('throttle:10,1,admin.clients.win-back')->name('clients.win-back');
    Route::post('/clients/bulk', [Admin\ClientController::class, 'bulk'])->middleware(['staff:admin', 'throttle:30,1,admin.clients.bulk'])->name('clients.bulk');
    Route::put('/clients/{user}', [Admin\ClientController::class, 'update'])->middleware('staff:admin')->whereNumber('user')->name('clients.update');
    // Only staff change a client's login email or switch their two-step sign-in (owner rule 2026-12-12; audited).
    Route::put('/clients/{user}/email', [Admin\ClientController::class, 'email'])->middleware(['staff:admin', 'throttle:20,1,admin.clients.email'])->whereNumber('user')->name('clients.email');
    // Log in as client (owner 2026-12-19, like WHMCS): opens the client's own client area; permission clients.login_as.
    Route::post('/clients/{user}/login-as', [Admin\ClientController::class, 'loginAs'])->middleware('throttle:20,1,admin.clients.login-as')->whereNumber('user')->name('clients.login-as');
    Route::put('/clients/{user}/two-factor', [Admin\ClientController::class, 'twoFactor'])->middleware(['staff:admin', 'throttle:20,1,admin.clients.two-factor'])->whereNumber('user')->name('clients.two-factor');
    // Permanent log of service / domain transfers between client accounts (read-only).
    Route::get('/transfers', [Admin\TransferController::class, 'index'])->middleware('staff:support,billing')->name('transfers');
    Route::get('/transfers/{transfer}', [Admin\TransferController::class, 'show'])->middleware('staff:support,billing')->whereNumber('transfer')->name('transfers.show');
    Route::post('/transfers/{transfer}/approve', [Admin\TransferController::class, 'approve'])->middleware(['staff:billing', 'throttle:20,1,admin.transfers.approve'])->whereNumber('transfer')->name('transfers.approve');
    Route::post('/transfers/{transfer}/reject', [Admin\TransferController::class, 'reject'])->middleware(['staff:billing', 'throttle:20,1,admin.transfers.reject'])->whereNumber('transfer')->name('transfers.reject');

    Route::middleware('staff:billing')->group(function () {
        Route::get('/services', [Admin\ServiceController::class, 'index'])->name('services');
        Route::get('/services/export', [Admin\ServiceController::class, 'export'])->name('services.export');
        Route::post('/services/bulk', [Admin\ServiceController::class, 'bulk'])->middleware('throttle:30,1,admin.services.bulk')->name('services.bulk');
        Route::post('/services/{service}/action', [Admin\ServiceController::class, 'action'])->name('services.action');
        Route::post('/services/{service}/cancel', [Admin\ServiceController::class, 'cancel'])->whereNumber('service')->name('services.cancel');
        Route::delete('/services/{service}', [Admin\ServiceController::class, 'destroy'])->whereNumber('service')->name('services.destroy');
        Route::put('/services/{service}/email', [Admin\ServiceController::class, 'email'])->whereNumber('service')->name('services.email');
        Route::post('/services/{service}/email/find', [Admin\ServiceController::class, 'findEmailOrder'])->whereNumber('service')->middleware('throttle:20,1,admin.services.email-find')->name('services.email-find');
        Route::post('/services/{service}/renew-paid', [Admin\ServiceController::class, 'renewPaid'])->whereNumber('service')->middleware('throttle:20,1,admin.services.renew-paid')->name('services.renew-paid');
        Route::put('/services/{service}/login-details', [Admin\ServiceController::class, 'loginDetails'])->whereNumber('service')->name('services.login-details');
        Route::get('/domains', [Admin\DomainController::class, 'index'])->name('domains');
        Route::get('/domains/export', [Admin\DomainController::class, 'export'])->name('domains.export');
        Route::get('/domains/mapping', [Admin\DomainMappingController::class, 'index'])->name('domains.mapping');
        Route::post('/domains/mapping', [Admin\DomainMappingController::class, 'store'])->middleware('throttle:20,1,admin.domains.mapping.store')->name('domains.mapping.store');
        Route::get('/domains/mapping/{domain}', [Admin\DomainMappingController::class, 'show'])->whereNumber('domain')->name('domains.mapping.show');
        Route::post('/domains/mapping/{domain}', [Admin\DomainMappingController::class, 'map'])->whereNumber('domain')->middleware('throttle:30,1,admin.domains.mapping.map')->name('domains.mapping.map');
        Route::put('/domains/mapping/{domain}/nameservers', [Admin\DomainMappingController::class, 'nameservers'])->whereNumber('domain')->middleware('throttle:30,1,admin.domains.mapping.ns')->name('domains.mapping.nameservers');
        Route::post('/domains/mapping/{domain}/account', [Admin\DomainMappingController::class, 'account'])->whereNumber('domain')->middleware('throttle:20,1,admin.domains.mapping.account')->name('domains.mapping.account');
        Route::put('/domains/mapping/{domain}/account/{registrar}', [Admin\DomainMappingController::class, 'updateAccount'])->whereNumber(['domain', 'registrar'])->middleware('throttle:20,1,admin.domains.mapping.account-update')->name('domains.mapping.account-update');
        Route::post('/domains/mapping/{domain}/check', [Admin\DomainMappingController::class, 'check'])->whereNumber('domain')->middleware('throttle:30,1,admin.domains.mapping.check')->name('domains.mapping.check');
        Route::delete('/domains/mapping/{domain}', [Admin\DomainMappingController::class, 'unmap'])->whereNumber('domain')->name('domains.mapping.unmap');
        Route::post('/domains/bulk', [Admin\DomainController::class, 'bulk'])->middleware('throttle:30,1,admin.domains.bulk')->name('domains.bulk');
        Route::get('/domains/{domain}', [Admin\DomainController::class, 'show'])->whereNumber('domain')->name('domains.show');
        Route::put('/domains/{domain}', [Admin\DomainController::class, 'update'])->whereNumber('domain')->name('domains.update');
        Route::delete('/domains/{domain}', [Admin\DomainController::class, 'destroy'])->whereNumber('domain')->name('domains.destroy');
        Route::post('/domains/{domain}/action', [Admin\DomainController::class, 'action'])->name('domains.action');
        Route::post('/domains/{domain}/epp', [Admin\DomainController::class, 'epp'])->middleware('throttle:20,1,admin.domains.epp')->name('domains.epp');
        Route::get('/invoices', [Admin\InvoiceController::class, 'index'])->name('invoices');
        Route::get('/invoices/export', [Admin\InvoiceController::class, 'export'])->name('invoices.export');
        Route::get('/invoices/create', [Admin\ManualInvoiceController::class, 'create'])->name('invoices.create');
        Route::post('/invoices', [Admin\ManualInvoiceController::class, 'store'])->middleware('throttle:30,1,admin.invoices.store')->name('invoices.store');
        Route::post('/invoices/{invoice}/email', [Admin\ManualInvoiceController::class, 'email'])->whereNumber('invoice')->middleware('throttle:20,1,admin.invoices.email')->name('invoices.email');
        Route::post('/invoices/bulk', [Admin\InvoiceController::class, 'bulk'])->middleware('throttle:30,1,admin.invoices.bulk')->name('invoices.bulk');
        Route::get('/invoices/{invoice}', [Admin\InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [Admin\InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
        Route::get('/invoices/{invoice}/credit-notes/{creditNote}/pdf', [Admin\InvoiceController::class, 'creditNotePdf'])->whereNumber(['invoice', 'creditNote'])->name('invoices.credit-note.pdf');
        Route::put('/invoices/lines', [Admin\InvoiceController::class, 'lines'])->middleware('throttle:30,1,admin.invoices.lines')->name('invoices.lines');
        Route::put('/invoices/{invoice}', [Admin\InvoiceController::class, 'update'])->whereNumber('invoice')->middleware('throttle:30,1,admin.invoices.update')->name('invoices.update');
        Route::put('/invoices/{invoice}/number', [Admin\InvoiceController::class, 'number'])->whereNumber('invoice')->name('invoices.number');
        Route::post('/invoices/{invoice}/paid', [Admin\InvoiceController::class, 'markPaid'])->name('invoices.paid');
        Route::post('/invoices/{invoice}/payments/{payment}/refunded', [Admin\InvoiceController::class, 'refundDone'])->name('invoices.refund-done');
        Route::post('/invoices/{invoice}/refund', [Admin\InvoiceController::class, 'refund'])->middleware('throttle:20,1,admin.invoices.refund')->name('invoices.refund');
        Route::post('/invoices/{invoice}/cancel', [Admin\InvoiceController::class, 'cancel'])->name('invoices.cancel');

        Route::prefix('quotes')->name('quotes')->group(function () {
            Route::get('/', [Admin\QuoteController::class, 'index'])->name('');
            Route::get('/new', [Admin\QuoteController::class, 'create'])->name('.create');
            Route::post('/', [Admin\QuoteController::class, 'store'])->middleware('throttle:30,1,admin.quotes.store')->name('.store');
            Route::get('/{quote}', [Admin\QuoteController::class, 'show'])->whereNumber('quote')->name('.show');
            Route::post('/{quote}/send', [Admin\QuoteController::class, 'send'])->whereNumber('quote')->name('.send');
            Route::post('/{quote}/convert', [Admin\QuoteController::class, 'convert'])->whereNumber('quote')->name('.convert');
            Route::post('/{quote}/decline', [Admin\QuoteController::class, 'decline'])->whereNumber('quote')->name('.decline');
        });

        Route::get('/wallet', [Admin\WalletController::class, 'index'])->name('wallet');
        Route::get('/renewals', [Admin\RenewalController::class, 'index'])->name('renewals');
        Route::put('/renewals', [Admin\RenewalController::class, 'update'])->name('renewals.update');
        Route::get('/transactions', [Admin\TransactionController::class, 'index'])->name('transactions');
        Route::get('/transactions/export', [Admin\TransactionController::class, 'export'])->name('transactions.export');
        Route::get('/transactions/proofs', [Admin\TransactionController::class, 'proofs'])->name('transactions.proofs');
        Route::get('/wallet/export', [Admin\WalletController::class, 'export'])->name('wallet.export');
        Route::get('/wallet/usdt', [Admin\UsdtController::class, 'index'])->name('wallet.usdt');
        Route::post('/wallet/usdt/{payment}/approve', [Admin\UsdtController::class, 'approve'])->middleware('throttle:30,1,admin.wallet.usdt.approve')->name('wallet.usdt.approve');
        Route::post('/wallet/usdt/{payment}/reject', [Admin\UsdtController::class, 'reject'])->middleware('throttle:30,1,admin.wallet.usdt.reject')->name('wallet.usdt.reject');
        Route::post('/clients/{user}/wallet', [Admin\WalletController::class, 'store'])->middleware('throttle:30,1,admin.clients.wallet')->name('clients.wallet');

        Route::get('/coupons', [Admin\CouponController::class, 'index'])->name('coupons');
        Route::get('/coupons/new', [Admin\CouponController::class, 'create'])->name('coupons.create');
        Route::post('/coupons', [Admin\CouponController::class, 'store'])->name('coupons.store');
        Route::get('/coupons/{coupon}/edit', [Admin\CouponController::class, 'edit'])->name('coupons.edit');
        Route::put('/coupons/{coupon}', [Admin\CouponController::class, 'update'])->name('coupons.update');
        Route::delete('/coupons/{coupon}', [Admin\CouponController::class, 'destroy'])->name('coupons.destroy');
    });

    // Orders (WHMCS-style): list, detail, accept / cancel / fraud / pending, delete, and "Add new order" for a client.
    // Guarded by config/permissions.php: admin.orders + admin.orders.show = orders.view, the rest orders.manage.
    Route::prefix('orders')->name('orders')->group(function () {
        Route::get('/', [Admin\OrderController::class, 'index'])->name('');
        Route::get('/export', [Admin\OrderController::class, 'export'])->name('.export');
        Route::post('/bulk', [Admin\OrderController::class, 'bulk'])->middleware('throttle:30,1,admin.orders.bulk')->name('.bulk');
        Route::get('/new', [Admin\OrderController::class, 'create'])->name('.create');
        Route::post('/', [Admin\OrderController::class, 'store'])->middleware('throttle:30,1,admin.orders.store')->name('.store');
        Route::get('/{order}', [Admin\OrderController::class, 'show'])->whereNumber('order')->name('.show');
        Route::post('/{order}/status', [Admin\OrderController::class, 'status'])->whereNumber('order')->middleware('throttle:30,1,admin.orders.status')->name('.status');
        Route::delete('/{order}', [Admin\OrderController::class, 'destroy'])->whereNumber('order')->name('.destroy');
    });
    // WHMCS-style billing edit of a service: first payment, recurring amount, cycle, next due date (services.manage).
    Route::put('/services/{service}/billing', [Admin\ServiceBillingController::class, 'update'])->whereNumber('service')->name('services.billing');
    // WHMCS-style product details: plan, server + username, domain, IP, status, password; optional change package / password on the server.
    Route::put('/services/{service}/details', [Admin\ServiceDetailsController::class, 'update'])->whereNumber('service')->middleware('throttle:30,1,admin.services.details')->name('services.details');

    // One service: details, lifecycle and the live VPS control panel (VpsManager audits every action). Support and
    // billing open it and run power / password / console; OS reinstall needs billing (lifecycle: services.action).
    Route::middleware('staff:support,billing')->prefix('services/{service}')->whereNumber('service')->name('services.')->group(function () {
        Route::get('/', [Admin\ServiceController::class, 'show'])->name('show');
        Route::get('/vps/status', [Admin\VpsController::class, 'status'])->middleware('throttle:60,1,admin.services.vps.status')->name('vps.status');
        Route::post('/vps/power', [Admin\VpsController::class, 'power'])->middleware('throttle:20,1,admin.services.vps.power')->name('vps.power');
        Route::post('/vps/password', [Admin\VpsController::class, 'password'])->middleware('throttle:5,10,admin.services.vps.password')->name('vps.password');
        Route::post('/vps/console', [Admin\VpsController::class, 'console'])->middleware('throttle:10,1,admin.services.vps.console')->name('vps.console');
        Route::post('/vps/reinstall', [Admin\VpsController::class, 'reinstall'])->middleware(['staff:billing', 'throttle:5,10,admin.services.vps.reinstall'])->name('vps.reinstall');
    });

    // DNS manager: zones and the zone editor (support + billing), providers and default nameservers (admin).
    Route::middleware('staff:support,billing')->prefix('dns')->name('dns')->group(function () {
        Route::get('/', [Admin\DnsController::class, 'index'])->name('');
        Route::get('/zones/{domain}', [Admin\DnsController::class, 'show'])->name('.show');
        Route::post('/zones/{domain}/records', [Admin\DnsController::class, 'store'])->middleware('throttle:60,1,admin.dns.records.store')->name('.records.store');
        Route::put('/zones/{domain}/records/{record}', [Admin\DnsController::class, 'update'])->middleware('throttle:60,1,admin.dns.records.update')->name('.records.update');
        Route::delete('/zones/{domain}/records/{record}', [Admin\DnsController::class, 'destroy'])->middleware('throttle:60,1,admin.dns.records.destroy')->name('.records.destroy');
        Route::post('/zones/{domain}/enable', [Admin\DnsController::class, 'enable'])->middleware('throttle:10,1,admin.dns.enable')->name('.enable');
        Route::post('/zones/{domain}/disable', [Admin\DnsController::class, 'disable'])->middleware('throttle:10,1,admin.dns.disable')->name('.disable');
        Route::post('/zones/{domain}/sync', [Admin\DnsController::class, 'sync'])->middleware('throttle:20,1,admin.dns.sync')->name('.sync');
        Route::post('/zones/{domain}/import', [Admin\DnsController::class, 'import'])->middleware('throttle:10,1,admin.dns.import')->name('.import');
        Route::post('/zones/{domain}/reset', [Admin\DnsController::class, 'reset'])->middleware('throttle:10,1,admin.dns.reset')->name('.reset');
        Route::post('/zones/{domain}/point', [Admin\DnsController::class, 'point'])->middleware('throttle:10,1,admin.dns.point')->name('.point');
        Route::get('/zones/{domain}/export', [Admin\DnsController::class, 'export'])->name('.export');
    });
    Route::middleware('staff:admin')->prefix('dns/providers')->name('dns.providers')->group(function () {
        Route::get('/', [Admin\DnsProviderController::class, 'index'])->name('');
        Route::get('/new', [Admin\DnsProviderController::class, 'create'])->name('.create');
        Route::post('/', [Admin\DnsProviderController::class, 'store'])->name('.store');
        Route::get('/{provider}/edit', [Admin\DnsProviderController::class, 'edit'])->name('.edit');
        Route::put('/{provider}', [Admin\DnsProviderController::class, 'update'])->whereNumber('provider')->name('.update');
        Route::delete('/{provider}', [Admin\DnsProviderController::class, 'destroy'])->name('.destroy');
        Route::post('/{provider}/test', [Admin\DnsProviderController::class, 'test'])->middleware('throttle:10,1,admin.dns.providers.test')->name('.test');
        Route::post('/{provider}/setup', [Admin\DnsProviderController::class, 'setup'])->middleware('throttle:5,1,admin.dns.providers.setup')->name('.setup');
        Route::put('/nameserver-policy', [Admin\DnsProviderController::class, 'policy'])->name('.policy');
        Route::put('/nameservers', [Admin\DnsProviderController::class, 'nameservers'])->name('.nameservers');
    });

    Route::middleware('staff:support')->group(function () {
        Route::get('/tickets', [Admin\TicketController::class, 'index'])->name('tickets');
        Route::get('/tickets/new', [Admin\TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [Admin\TicketController::class, 'store'])->middleware('throttle:30,1,admin.tickets.store')->name('tickets.store');
        Route::get('/tickets/{ticket}', [Admin\TicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/reply', [Admin\TicketController::class, 'reply'])->name('tickets.reply');
        Route::put('/tickets/{ticket}', [Admin\TicketController::class, 'update'])->name('tickets.update');
        Route::get('/tickets/{ticket}/attachments/{attachment}', [Admin\TicketController::class, 'attachment'])->name('tickets.attachment');
    });

    Route::middleware('staff:admin')->group(function () {
        Route::get('/pricing', [Admin\PricingController::class, 'index'])->name('pricing');
        // Like WHMCS: product list, one edit page per plan (Details / Pricing / Setup / Specs), domain pricing on its own page.
        Route::get('/pricing/products/{plan}', [Admin\PricingController::class, 'edit'])->whereNumber('plan')->name('pricing.plan');
        Route::put('/pricing/products/{plan}', [Admin\PricingController::class, 'update'])->whereNumber('plan')->name('pricing.plan.update');
        Route::get('/pricing/domains', [Admin\PricingController::class, 'domains'])->name('pricing.domains');
        Route::post('/pricing/plans/{group}', [Admin\PricingController::class, 'plans'])->name('pricing.plans');
        Route::post('/pricing/tlds', [Admin\PricingController::class, 'tlds'])->name('pricing.tlds');
        Route::post('/pricing/tlds/add', [Admin\PricingController::class, 'addTld'])->name('pricing.tlds.add');
        Route::post('/pricing/currencies', [Admin\PricingController::class, 'currencies'])->name('pricing.currencies');

        Route::get('/themes', [Admin\ThemeController::class, 'index'])->name('themes');
        Route::get('/themes/{slug}/screenshot', [Admin\ThemeController::class, 'screenshot'])->name('themes.screenshot');
        Route::post('/themes/{slug}/activate', [Admin\ThemeController::class, 'activate'])->name('themes.activate');

        Route::get('/gateways', [Admin\GatewayController::class, 'index'])->name('gateways');
        Route::put('/gateways/{gateway}', [Admin\GatewayController::class, 'update'])->whereIn('gateway', ['razorpay', 'stripe', 'dodo', 'usdt', 'offline'])->name('gateways.update');
        Route::post('/gateways/{gateway}/test', [Admin\GatewayController::class, 'test'])->whereIn('gateway', ['razorpay', 'stripe', 'dodo', 'usdt'])->middleware('throttle:10,1,admin.gateways.test')->name('gateways.test');

        Route::get('/email-templates', [Admin\EmailTemplateController::class, 'index'])->name('email-templates');
        Route::get('/email-templates/{slug}', [Admin\EmailTemplateController::class, 'edit'])->name('email-templates.edit');
        Route::put('/email-templates/{slug}', [Admin\EmailTemplateController::class, 'update'])->name('email-templates.update');
        Route::post('/email-templates/{slug}/reset', [Admin\EmailTemplateController::class, 'reset'])->name('email-templates.reset');
        Route::post('/email-templates/{slug}/test', [Admin\EmailTemplateController::class, 'test'])->middleware('throttle:10,1,admin.email-templates.test')->name('email-templates.test');

        Route::get('/mass-mail', [Admin\MassMailController::class, 'index'])->name('mass-mail');
        Route::post('/mass-mail', [Admin\MassMailController::class, 'send'])->middleware('throttle:5,1,admin.mass-mail.send')->name('mass-mail.send');

        Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::put('/settings/admin-path', [Admin\SettingsController::class, 'updateAdminPath'])->middleware('throttle:10,1,admin.settings.admin-path')->name('settings.admin-path');
        Route::put('/settings/captcha', [Admin\CaptchaController::class, 'update'])->name('settings.captcha');
        Route::post('/settings/captcha/switch', [Admin\CaptchaController::class, 'toggle'])->middleware('throttle:10,1,admin.settings.captcha.toggle')->name('settings.captcha.toggle');
        Route::put('/settings/order-alerts', [Admin\NotificationSettingsController::class, 'update'])->name('settings.alerts');
        Route::put('/settings/email-code', [Admin\SettingsController::class, 'emailVerification'])->name('settings.email-code');
        Route::put('/settings/order-number', [Admin\SettingsController::class, 'orderNumber'])->name('settings.order-number');
        Route::put('/settings/invoice-number', [Admin\SettingsController::class, 'invoiceNumber'])->name('settings.invoice-number');
        Route::put('/settings/mcp', [Admin\SettingsController::class, 'mcp'])->name('settings.mcp');
        Route::post('/settings/mcp/revoke-all', [Admin\SettingsController::class, 'mcpRevokeAll'])->middleware('throttle:5,1,admin.settings.mcp.revoke')->name('settings.mcp.revoke');
        Route::put('/settings/other-dashboards', [Admin\SettingsController::class, 'otherDashboards'])->name('settings.other-dashboards');
        Route::put('/settings/smtp', [Admin\MailSettingsController::class, 'update'])->name('settings.smtp');
        Route::post('/settings/smtp/test', [Admin\MailSettingsController::class, 'test'])->middleware('throttle:5,1,admin.settings.smtp.test')->name('settings.smtp.test');
        Route::put('/settings/domain-search', [Admin\DomainSearchSettingsController::class, 'update'])->name('settings.domain-search');
        Route::post('/settings/domain-search/test', [Admin\DomainSearchSettingsController::class, 'test'])->middleware('throttle:10,1,admin.settings.domain-search.test')->name('settings.domain-search.test');
        Route::put('/settings/email-provider', [Admin\EmailProviderSettingsController::class, 'update'])->name('settings.email-provider');
        Route::post('/settings/email-provider/balance', [Admin\EmailProviderSettingsController::class, 'balance'])->middleware('throttle:10,1,admin.settings.email-provider.balance')->name('settings.email-provider.balance');
        Route::post('/settings/order-alerts/test', [Admin\NotificationSettingsController::class, 'test'])->middleware('throttle:5,1,admin.settings.alerts.test')->name('settings.alerts.test');
        Route::post('/settings/order-alerts/test-mail', [Admin\NotificationSettingsController::class, 'testMail'])->middleware('throttle:5,1,admin.settings.alerts.test-mail')->name('settings.alerts.test-mail');

        Route::get('/servers', [Admin\ServerController::class, 'index'])->name('servers');
        // Suspended here, but is it on the server? (owner 2026-12-30)
        Route::get('/servers/suspended', [Admin\SuspensionController::class, 'index'])->middleware('throttle:20,1,admin.servers.suspensions')->name('servers.suspensions');
        Route::post('/servers/{server}/suspended', [Admin\SuspensionController::class, 'apply'])->middleware('throttle:10,1,admin.servers.suspensions.apply')->name('servers.suspensions.apply');
        Route::get('/servers/new', [Admin\ServerController::class, 'create'])->name('servers.create');
        Route::post('/servers', [Admin\ServerController::class, 'store'])->name('servers.store');
        Route::get('/servers/{server}/edit', [Admin\ServerController::class, 'edit'])->name('servers.edit');
        Route::put('/servers/{server}', [Admin\ServerController::class, 'update'])->name('servers.update');
        Route::delete('/servers/inactive', [Admin\ServerController::class, 'destroyInactive'])->name('servers.destroy-inactive');
        Route::delete('/servers/{server}', [Admin\ServerController::class, 'destroy'])->name('servers.destroy');
        Route::post('/servers/{server}/test', [Admin\ServerController::class, 'test'])->middleware('throttle:10,1,admin.servers.test')->name('servers.test');
        Route::post('/servers/{server}/packages', [Admin\ServerController::class, 'packages'])->middleware('throttle:10,1,admin.servers.packages')->name('servers.packages');
        Route::post('/servers/{server}/accounts', [Admin\ServerController::class, 'accounts'])->middleware('throttle:10,1,admin.servers.accounts')->name('servers.accounts');
        Route::post('/servers/{server}/nameservers', [Admin\ServerController::class, 'nameservers'])->middleware('throttle:10,1,admin.servers.nameservers')->name('servers.nameservers');
        Route::post('/servers/{server}/live', [Admin\ServerController::class, 'live'])->middleware('throttle:60,1,admin.servers.live')->name('servers.live');
        Route::post('/servers/{server}/login', [Admin\ServerController::class, 'login'])->middleware('throttle:10,1,admin.servers.login')->name('servers.login');

        Route::get('/registrars', [Admin\RegistrarController::class, 'index'])->name('registrars');
        Route::post('/registrars/buying', [Admin\RegistrarController::class, 'buying'])->name('registrars.buying');
        Route::put('/registrars/{module}', [Admin\RegistrarController::class, 'update'])->name('registrars.update');
        Route::post('/registrars/{module}/test', [Admin\RegistrarController::class, 'test'])->middleware('throttle:10,1,admin.registrars.test')->name('registrars.test');

        Route::get('/vps-nodes', [Admin\VpsNodeController::class, 'index'])->name('vps-nodes');
        Route::get('/vps-nodes/new', [Admin\VpsNodeController::class, 'create'])->name('vps-nodes.create');
        Route::post('/vps-nodes', [Admin\VpsNodeController::class, 'store'])->name('vps-nodes.store');
        Route::get('/vps-nodes/{node}/edit', [Admin\VpsNodeController::class, 'edit'])->name('vps-nodes.edit');
        Route::put('/vps-nodes/{node}', [Admin\VpsNodeController::class, 'update'])->name('vps-nodes.update');
        Route::delete('/vps-nodes/{node}', [Admin\VpsNodeController::class, 'destroy'])->name('vps-nodes.destroy');
        Route::post('/vps-nodes/{node}/test', [Admin\VpsNodeController::class, 'test'])->middleware('throttle:10,1,admin.vps-nodes.test')->name('vps-nodes.test');
        Route::put('/vps-nodes/services/{service}', [Admin\VpsNodeController::class, 'link'])->name('vps-nodes.link');

        Route::get('/audit', Admin\AuditController::class)->name('audit');
        Route::get('/client-log', [Admin\ActivityLogController::class, 'index'])->name('activity');

        // Team: staff members and WHMCS-style roles (permission checklists, config/permissions.php: staff.manage).
        Route::prefix('staff')->name('staff')->group(function () {
            Route::get('/', [Admin\StaffController::class, 'index'])->name('');
            Route::post('/', [Admin\StaffController::class, 'store'])->middleware('throttle:20,1,admin.staff.store')->name('.store');
            Route::put('/{user}', [Admin\StaffController::class, 'update'])->whereNumber('user')->name('.update');
            Route::post('/{user}/toggle', [Admin\StaffController::class, 'toggle'])->whereNumber('user')->name('.toggle');
            Route::delete('/{user}', [Admin\StaffController::class, 'destroy'])->whereNumber('user')->name('.destroy');
            Route::get('/roles', [Admin\StaffRoleController::class, 'index'])->name('.roles');
            Route::get('/roles/new', [Admin\StaffRoleController::class, 'create'])->name('.roles.create');
            Route::post('/roles', [Admin\StaffRoleController::class, 'store'])->name('.roles.store');
            Route::get('/roles/{role}/edit', [Admin\StaffRoleController::class, 'edit'])->whereNumber('role')->name('.roles.edit');
            Route::put('/roles/{role}', [Admin\StaffRoleController::class, 'update'])->whereNumber('role')->name('.roles.update');
            Route::delete('/roles/{role}', [Admin\StaffRoleController::class, 'destroy'])->whereNumber('role')->name('.roles.destroy');
        });

        Route::get('/migrate-whmcs', [Admin\MigrateController::class, 'index'])->name('migrate');
        Route::post('/migrate-whmcs', [Admin\MigrateController::class, 'store'])->middleware('throttle:6,1,admin.migrate')->name('migrate.store');
        Route::post('/migrate-whmcs/source', [Admin\MigrateController::class, 'source'])->middleware('throttle:10,1,admin.migrate.source')->name('migrate.source');
        Route::delete('/migrate-whmcs/source', [Admin\MigrateController::class, 'forgetSource'])->middleware('throttle:10,1,admin.migrate.source')->name('migrate.source.forget');
        Route::post('/migrate-whmcs/products', [Admin\MigrateController::class, 'mapProducts'])->middleware('throttle:20,1,admin.migrate.products')->name('migrate.products');
        Route::post('/migrate-whmcs/sync', [Admin\MigrateController::class, 'sync'])->middleware('throttle:10,1,admin.migrate.sync')->name('migrate.sync');
        Route::post('/migrate-whmcs/sync-now', [Admin\MigrateController::class, 'syncNow'])->middleware('throttle:6,1,admin.migrate.sync-now')->name('migrate.sync-now');
        Route::post('/migrate-whmcs/switch-over', [Admin\MigrateController::class, 'switchOver'])->middleware('throttle:6,1,admin.migrate.switch-over')->name('migrate.switch-over');
        Route::get('/migrate-whmcs/runs/{run}', [Admin\MigrateController::class, 'show'])->name('migrate.show');
    });
});

// Gateway webhooks: CSRF-exempt (bootstrap/app.php), verified by signature.
Route::post('/webhooks/razorpay', [WebhookController::class, 'razorpay'])->name('webhooks.razorpay');
Route::post('/webhooks/stripe', [WebhookController::class, 'stripe'])->name('webhooks.stripe');
Route::post('/webhooks/dodo', [WebhookController::class, 'dodo'])->name('webhooks.dodo');
