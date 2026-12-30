<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\Gstin;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** White-label settings: brand, contact, GST identity and the active frontend theme. Applied site-wide at once. */
class SettingsController extends Controller
{
    public function __construct(private readonly BrandService $brand, private readonly ThemeManager $themes) {}

    public function edit(): View
    {
        return view('admin.settings', [
            'fields' => BrandService::FIELDS,
            'values' => $this->brand->values(),
            'themes' => $this->themes->available(),
            'activeTheme' => $this->themes->active(),
            'alerts' => app(\App\Services\Notify\NotifySettings::class)->form(), // order alerts (token never included)
            'smtp' => app(\App\Services\Mail\MailSettings::class)->form(), // outgoing email (password never included)
            'emailVerification' => \App\Support\EmailVerification::required(),
            'nextOrderNumber' => \App\Support\OrderNumber::preview(),
            'nextInvoiceNumber' => \App\Support\InvoiceNumber::preview(false),
            'nextGstNumber' => \App\Support\InvoiceNumber::preview(true),
            'gstNumberYearly' => \App\Support\InvoiceNumber::gstIsYearly(),
            'mcp' => [
                'enabled' => \App\Support\Mcp::enabled(),
                'actions' => \App\Support\Mcp::actionsEnabled(),
                'endpoint' => \App\Support\Mcp::endpoint(),
                'connections' => \App\Models\McpToken::connected()->count(),
                'clients' => \App\Models\McpToken::connected()->distinct()->count('user_id'),
            ],
            'domainSearch' => app(\App\Services\Domains\DomainSearchSettings::class)->form(), // domain search source (API key never included)
            'emailProvider' => app(\App\Services\Email\ResellerClubSettings::class)->form() + \App\Http\Controllers\Admin\EmailProviderSettingsController::panel(), // ResellerClub (API key never included)
        ]);
    }

    /**
     * Other dashboards (e.g. the SaluteHost admin) for the top bar "Switch" menu. Each row is a name + an https address;
     * a row left empty is removed, the blank row at the end adds one. Only the address is stored: staff log in there themselves.
     */
    public function otherDashboards(Request $request): RedirectResponse
    {
        $rows = collect($request->input('dashboards', []))
            ->filter(fn ($row) => is_array($row) && (filled($row['name'] ?? null) || filled($row['url'] ?? null)))
            ->values()->all();
        $data = validator(['dashboards' => $rows], [
            'dashboards' => ['array', 'max:'.\App\Support\OtherDashboards::MAX],
            'dashboards.*.name' => ['required', 'string', 'max:40'],
            'dashboards.*.url' => ['required', 'string', 'max:255', 'url:https,http'],
        ], [
            'dashboards.*.name.required' => 'Give each dashboard a name.',
            'dashboards.*.url.required' => 'Give each dashboard its address.',
            'dashboards.*.url.url' => 'Enter the full address, like https://salutehost.com/admin.',
        ])->validateWithBag('dashboards');

        $list = collect($data['dashboards'] ?? [])->map(fn ($d) => ['name' => trim($d['name']), 'url' => trim($d['url'])])->values()->all();
        \App\Support\OtherDashboards::save($list);
        Audit::log('settings.other_dashboards', null, ['dashboards' => collect($list)->map(fn ($d) => $d['name'].' '.$d['url'])->all()]);

        return redirect()->to(route('admin.settings').'#other-dashboards')->with('status', $list === [] ? 'Other dashboards removed.' : 'Other dashboards saved. Open them from Switch in the top bar.');
    }

    /** Client MCP emergency switch (owner 2026-12-18): off = /mcp and its sign-in refuse at once; connections are kept. */
    public function mcp(Request $request): RedirectResponse
    {
        $on = $request->boolean('mcp_enabled');
        \App\Support\Mcp::set($on);
        $meta = ['on' => $on];
        if ($request->has('mcp_actions')) { // off = every connection is read only (no changes, no payments)
            \App\Support\Mcp::setActions($meta['actions'] = $request->boolean('mcp_actions'));
        }
        Audit::log('settings.mcp', null, $meta);

        return redirect()->to(route('admin.settings').'#mcp')->with('status', $on ? 'AI assistant access (MCP) is on for clients.' : 'AI assistant access (MCP) is switched off. Every AI app is refused until you switch it on.');
    }

    /** Disconnect every AI app and token of every client (they must connect again). */
    public function mcpRevokeAll(): RedirectResponse
    {
        $count = \App\Models\McpToken::whereNull('revoked_at')->update(['revoked_at' => now(), 'refresh_hash' => null]);
        Audit::log('settings.mcp_revoke_all', null, ['tokens' => $count]);

        return redirect()->to(route('admin.settings').'#mcp')->with('status', "Disconnected {$count} AI connections. Clients must connect again.");
    }

    /** The number the next order starts from, with or without text in front (owner 2026-12-25). Older orders keep theirs. */
    public function orderNumber(Request $request): RedirectResponse
    {
        $data = validator(['order_number' => trim((string) (is_string($request->input('order_number')) ? $request->input('order_number') : ''))], [
            'order_number' => ['required', 'regex:'.\App\Support\OrderNumber::PATTERN, 'not_regex:/\d{10,}$/', \Illuminate\Validation\Rule::unique('orders', 'number')],
        ], [
            'order_number.required' => 'Enter a number, or text and a number, like AH-1001.',
            'order_number.regex' => 'Use up to 20 letters, digits, - _ / . or #, without spaces. Example: AH-1001.',
            'order_number.not_regex' => 'The number at the end can have at most 9 digits.',
            'order_number.unique' => 'An order already has this number. Choose another start.',
        ])->validateWithBag('orderNumber');
        $from = \App\Support\OrderNumber::preview();
        $next = \App\Support\OrderNumber::set($data['order_number']);
        Audit::log('settings.order_number', null, ['from' => $from, 'to' => $next]);

        return redirect()->to(route('admin.settings').'#order-number')->with('status', 'Saved. The next order gets the number '.$next.'.');
    }

    /** Numbers of the next normal and GST invoice (owner 2026-12-30). Invoices that have a number keep it. */
    public function invoiceNumber(Request $request): RedirectResponse
    {
        $text = fn (string $key) => trim((string) (is_string($request->input($key)) ? $request->input($key) : ''));
        $free = function (string $attribute, mixed $value, \Closure $fail) {
            if (\App\Support\InvoiceNumber::isUsed((string) $value)) {
                $fail('An invoice already has this number. Choose another start.');
            }
        };
        $rules = ['regex:'.\App\Support\InvoiceNumber::PATTERN, 'not_regex:/\d{10,}$/', $free];
        $data = validator(['invoice_number' => $text('invoice_number'), 'gst_invoice_number' => $text('gst_invoice_number')], [
            'invoice_number' => ['required', ...$rules],
            'gst_invoice_number' => ['nullable', 'different:invoice_number', ...$rules],
        ], [
            'invoice_number.required' => 'Enter the next invoice number, like 200001.',
            '*.regex' => 'Use up to 16 letters, digits, - _ / . or #, without spaces.',
            '*.not_regex' => 'The number at the end can have at most 9 digits.',
            'gst_invoice_number.different' => 'GST invoices need their own number series.',
        ])->validateWithBag('invoiceNumber');
        $from = [\App\Support\InvoiceNumber::preview(false), \App\Support\InvoiceNumber::preview(true)];
        $to = [\App\Support\InvoiceNumber::set(false, $data['invoice_number']), \App\Support\InvoiceNumber::set(true, $data['gst_invoice_number'] ?: null)];
        Audit::log('settings.invoice_number', null, ['from' => $from, 'to' => $to]);

        return redirect()->to(route('admin.settings').'#invoice-number')->with('status', "Saved. The next invoice gets {$to[0]}, the next GST invoice {$to[1]}.");
    }

    /** Sign-up email code on/off (keep it off until SMTP is set up). */
    public function emailVerification(Request $request): RedirectResponse
    {
        $on = $request->boolean('email_verification');
        \App\Support\EmailVerification::set($on);
        Audit::log('settings.email_verification', null, ['on' => $on]);

        return redirect()->to(route('admin.settings').'#email-code')->with('status', $on ? 'New accounts must now enter the email code.' : 'Email code switched off: new accounts open the client area straight away.');
    }

    /**
     * Moves the admin area (and its staff login) to a new path, like renaming the WHMCS admin folder. The path must not
     * clash with a public page. Cached routes are rebuilt so the change applies at once.
     */
    public function updateAdminPath(Request $request): RedirectResponse
    {
        $current = (string) config('admin.path');
        $reserved = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->map(fn ($route) => strtolower(explode('/', $route->uri())[0]))
            ->reject(fn ($segment) => $segment === $current || $segment === '' || str_starts_with($segment, '{'))
            ->merge(['api', 'storage', 'build', 'vendor', 'up', 'webhooks'])->unique()->values()->all();

        $data = $request->validate([
            'admin_path' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn($reserved)],
        ], [
            'admin_path.regex' => 'Use lowercase letters, numbers and single dashes only, like team-panel-7.',
            'admin_path.not_in' => 'That path is already used by a page of the site. Pick another.',
        ]);
        $path = $data['admin_path'];
        if ($path === $current) {
            return back()->with('status', 'The admin URL is unchanged.');
        }

        $this->brand->set(['admin_path' => $path]);
        Audit::log('settings.admin_path_changed', null, ['from' => $current, 'to' => $path]);
        if (app()->routesAreCached()) {
            \Illuminate\Support\Facades\Artisan::call('route:cache');
        }

        return redirect()->to(url($path.'/settings'))->with('status', 'Admin URL changed. Staff now sign in at '.url($path.'/login').'. Bookmark it.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'logo_url' => ['nullable', 'url:https', 'max:500'],
            'legal_name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'invoice_address' => ['nullable', 'string', 'max:300'],
            'gstin' => ['nullable', 'string', new Gstin],
            'support_email' => ['nullable', 'email', 'max:120'],
            'sales_email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?\d{8,15}$/'],
            'sales_whatsapp' => ['nullable', 'string', 'regex:/^\+?\d{8,15}$/'],
            'theme' => ['sometimes', Rule::in(array_keys($this->themes->available()))],
        ], ['whatsapp.regex' => 'Digits only, with the country code, like 919876543210.', 'sales_whatsapp.regex' => 'Digits only, with the country code, like 919876543210.']);

        if (! empty($data['gstin'])) {
            $data['gstin'] = strtoupper($data['gstin']);
        }
        $before = $this->brand->values();
        $this->brand->set(array_map(fn ($v) => $v ?? '', $data));
        Audit::log('settings.updated', null, ['changed' => array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($before, $data))))]);

        return redirect()->route('admin.settings')->with('status', 'Saved. The whole site, emails and new invoices now use these details.');
    }
}
