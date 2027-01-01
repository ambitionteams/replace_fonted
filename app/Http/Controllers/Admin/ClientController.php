<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MassMailMessage;
use App\Models\EmailLog;
use App\Models\PromoCode;
use App\Models\User;
use App\Support\AdminTable;
use App\Support\Audit;
use App\Support\StaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientController extends Controller
{
    /** "Using us" filter: none = active client accounts with no active hosting/service and no active domain (follow-up list). */
    public const STATUSES = ['' => 'Any status', 'active' => 'Active', 'inactive' => 'Inactive', 'closed' => 'Closed'];

    public const USAGE = ['' => 'Any', 'none' => 'No active service or domain', 'using' => 'Has an active service or domain'];

    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);

        return view('admin.clients.index', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'clients' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
            'offers' => $request->query('usage') === 'none'
                ? PromoCode::where('audience', 'no_active_service')->latest('id')->limit(5)->get() : collect(),
        ]);
    }

    /**
     * Win-back offer: one coupon only clients with nothing active can use (PromoCode audience no_active_service, once per
     * client, expires), then the list of those clients with the code and a ready message, for the sales team.
     */
    /** "Add new client" (owner 2026-12-16): sales / billing staff open an account for a client who has none. */
    public function create(): View
    {
        return view('admin.clients.create');
    }

    public function store(\App\Http\Requests\Admin\StoreClientRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $client = new User;
        $client->forceFill($request->billingDetails() + [
            'account_type' => $data['account_type'],
            'email' => $data['email'],
            'role' => 'client',
            // No password typed: a random one nobody knows; the client sets their own with "Forgot password".
            'password' => filled($data['password'] ?? null) ? $data['password'] : Str::password(40),
        ])->save();
        Audit::log('client.created', $client, ['client_number' => $client->client_number, 'by_staff' => true]);

        $welcome = (bool) ($data['welcome'] ?? false) && app(\App\Services\Mail\WelcomeEmail::class)->send($client);
        $message = 'Client #'.($client->client_number ?? $client->id).' created.'
            .(filled($data['password'] ?? null) ? '' : ' They can set their password with "Forgot password" on the login page.')
            .($welcome ? ' Welcome email sent.' : '');

        if (($data['then'] ?? null) === 'order' && $request->user()->hasAnyPermission('orders.create', 'orders.manage')) {
            return redirect()->route('admin.orders.create', ['client' => $client->id])->with('status', $message);
        }

        return redirect()->route('admin.clients.show', $client)->with('status', $message);
    }

    public function winBack(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'percent' => ['required', 'integer', 'min:5', 'max:90'],
            'days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        do {
            $code = 'COMEBACK'.Str::upper(Str::random(5));
        } while (PromoCode::where('code', $code)->exists());

        $promo = PromoCode::create([
            'code' => $code, 'description' => 'Welcome back offer', 'type' => 'percent', 'value' => $data['percent'],
            'currency' => null, 'applies_to' => null, 'once_per_client' => true, 'is_active' => true,
            'starts_at' => now(), 'expires_at' => now('Asia/Kolkata')->addDays((int) $data['days'])->endOfDay()->utc(), 'audience' => 'no_active_service',
        ]);
        $count = $this->winBackClients()->count();
        Audit::log('coupon.win_back', $promo, ['percent' => (int) $data['percent'], 'days' => (int) $data['days'], 'clients' => $count]);

        try {
            app(\App\Services\Notify\Telegram::class)->toTeam('<b>Win-back offer '.e($code).'</b>: '.(int) $data['percent'].'% off till '
                .$promo->expires_at->timezone('Asia/Kolkata')->format('j M Y').' for '.number_format($count).' clients with no active service. Download the list in the admin: Clients, Using us "No active service or domain", Export CSV.');
        } catch (\Throwable) {
            // Telegram not set up: the list is still in the admin
        }

        return redirect()->route('admin.clients', ['usage' => 'none', 'offer' => $promo->id])
            ->with('status', "Offer {$code} created ({$data['percent']}% off, valid {$data['days']} days) for ".number_format($count).' clients. Export CSV now includes the code and a ready message.');
    }

    /** Active client accounts with no active service and no active domain (the win-back list). */
    private function winBackClients(): Builder
    {
        return User::where('role', 'client')->where('status', 'active')
            ->whereDoesntHave('services', fn ($s) => $s->where('status', 'active'))
            ->whereDoesntHave('domains', fn ($d) => $d->where('status', 'active'));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('client.exported', null, ['filters' => $request->only(['q', 'role', 'status', 'usage', 'offer'])]);
        // Win-back: with ?offer= the list carries the code and a message the team can send (WhatsApp / email, no links).
        $offer = $request->query('usage') === 'none' && $request->filled('offer')
            ? PromoCode::where('audience', 'no_active_service')->find((int) $request->query('offer')) : null;
        $brand = (string) config('ambition.brand');

        // Never export passwords, 2FA secrets, or support PINs in CSV spreadsheets.
        return AdminTable::streamCsv(
            ($request->query('usage') === 'none' ? 'clients-no-active-service-' : 'clients-').now()->format('Y-m-d').'.csv',
            array_merge([
                'Client #', 'Name', 'Email', 'Company', 'Phone', 'Account Type', 'GSTIN',
                'Location', 'Role', 'Status', 'Active Services', 'Active Domains',
                'Wallet Balance', 'Wallet Currency', 'Joined',
            ], $offer ? ['Offer Code', 'Discount', 'Valid Till', 'Message'] : []),
            function () use ($query, $offer, $brand) {
                foreach ($query->cursor() as $client) {
                    yield array_merge([
                        $client->client_number ? '#'.$client->client_number : '',
                        $client->name,
                        $client->email,
                        $client->company ?? '',
                        $client->phone ?? '',
                        User::ACCOUNT_TYPES[$client->account_type] ?? 'Personal',
                        $client->gstin ?? '',
                        $client->stateName() ?? $client->country ?? '',
                        $client->staffRoleName(),
                        $client->status,
                        (int) $client->services_count,
                        (int) $client->domains_count,
                        number_format((float) ($client->wallet_balance ?? 0), 2, '.', ''),
                        $client->wallet_currency ?? '',
                        $client->created_at?->toDateString() ?? '',
                    ], $offer ? [
                        $offer->code, $offer->label(), $offer->expires_at?->timezone('Asia/Kolkata')->format('j M Y') ?? '',
                        'Dear '.Str::of((string) $client->name)->before(' ')->trim().', we miss you at '.$brand.'! Come back with '.$offer->label()
                            .' on any hosting, VPS or domain: use code '.$offer->code.' at checkout on our website. Valid till '
                            .($offer->expires_at?->timezone('Asia/Kolkata')->format('j M Y') ?? 'soon').'.',
                    ] : []);
                }
            }
        );
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['activate', 'deactivate', 'close'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.max(AdminTable::PER_PAGE)],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Select at least one client first.',
        ]);

        $targetStatus = match ($data['bulk_action']) {
            'activate' => 'active',
            'deactivate' => 'inactive',
            'close' => 'closed',
        };

        $users = User::whereIn('id', $data['ids'])->get();
        $updated = 0;
        $skipped = 0;

        foreach ($users as $client) {
            if ($client->is($request->user()) || ! StaffAccess::mayChange($request->user(), $client)) {
                $skipped++;
                continue;
            }
            if ($client->isAdministrator() && $targetStatus !== 'active' && User::activeAdministrators()->count() <= 1) {
                $skipped++;
                continue;
            }
            if ($client->status !== $targetStatus) {
                $client->forceFill(['status' => $targetStatus])->save();
            }
            $updated++;
        }

        Audit::log('client.bulk_action', null, [
            'action' => $data['bulk_action'],
            'selected' => $users->count(),
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        $msg = "Updated {$updated} ".str('account')->plural($updated)." to {$targetStatus}.";
        if ($skipped > 0) {
            $msg .= " {$skipped} skipped (your own account, staff accounts and the last administrator are protected).";
        }

        return back()->with($updated > 0 ? 'status' : 'error', $msg);
    }

    /**
     * "Verify a caller": staff type the 6-digit support PIN the client reads out. Posted (never in a URL or a log),
     * exact match only; the audit line records who looked up which client, not the PIN.
     */
    public function pin(Request $request): RedirectResponse
    {
        $pin = $request->validate(['pin' => ['required', 'digits:6']], ['pin.digits' => 'A support PIN has 6 digits.'])['pin'];
        $client = User::where('support_pin', $pin)->first();
        if (! $client) {
            Audit::log('client.pin_lookup', null, ['found' => false]);

            return back()->withErrors(['pin' => 'No client has this support PIN. Ask the caller to read it again from their client area.']);
        }
        Audit::log('client.pin_lookup', $client, ['found' => true]);

        return redirect()->route('admin.clients.show', $client)
            ->with('status', 'Support PIN verified: this caller is '.$client->name.($client->clientLabel() ? ' ('.$client->clientLabel().')' : '').'.');
    }

    /** Each tab is its own page of rows (a client may hold hundreds of domains), with its own page name, so tabs page apart. */
    public const TAB_PER_PAGE = 25;

    public function show(Request $request, User $user): View
    {
        $page = fn ($query, string $tab) => $query->paginate(self::TAB_PER_PAGE, ['*'], $tab.'_page')->withQueryString()->fragment($tab);
        $like = fn (string $param) => '%'.addcslashes(trim((string) $request->query($param, '')), '%_\\').'%';
        $sq = trim((string) $request->query('sq', ''));
        $dq = trim((string) $request->query('dq', ''));

        $emailLogs = $page($user->emailLogs()->with('sentBy:id,name')->latest('id'), 'emails');

        return view('admin.clients.show', [
            'client' => $user,
            'services' => $page($user->services()->latest()->orderByDesc('id')
                ->when($sq !== '', fn ($q) => $q->where(fn ($w) => $w->where('domain', 'like', $like('sq'))->orWhere('username', 'like', $like('sq'))
                    ->orWhere('legacy_whmcs_service_id', ctype_digit($sq) ? (int) $sq : 0))), 'services'),
            'domains' => $page($user->domains()->latest()->orderByDesc('id')
                ->when($dq !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like('dq'))
                    ->orWhere('legacy_whmcs_domain_id', ctype_digit($dq) ? (int) $dq : 0))), 'domains'),
            'invoices' => $page($user->invoices()->latest('id'), 'invoices'),
            'tickets' => $page($user->tickets()->latest('id'), 'tickets'),
            'emailLogs' => $emailLogs,
            'walletLines' => $user->walletTransactions()->limit(5)->get(),
            'transfers' => \App\Models\ServiceTransfer::involving($user)->latest('id')->limit(20)->get(),
            'walletCurrency' => $user->wallet_currency ?? app(\App\Services\Billing\BillingService::class)->currencyFor($user),
        ]);
    }

    public function resendEmail(Request $request, User $user, EmailLog $emailLog): RedirectResponse
    {
        abort_unless($emailLog->user_id === $user->id || strcasecmp($emailLog->to_email, $user->email) === 0, 404);

        $staff = $request->user();
        Mail::to($user->email)->send(new MassMailMessage(
            $emailLog->subject,
            $emailLog->body,
            $staff->id,
            'ResentEmail'
        ));

        EmailLog::create([
            'user_id' => $user->id,
            'to_email' => strtolower($user->email),
            'subject' => $emailLog->subject,
            'body' => $emailLog->body,
            'mailable' => 'ResentEmail',
            'status' => 'queued',
            'sent_by_id' => $staff->id,
            'created_at' => now(),
        ]);

        Audit::log('client.email_resent', $user, ['email_log_id' => $emailLog->id, 'subject' => $emailLog->subject]);

        return redirect()->to(route('admin.clients.show', $user).'#emails')
            ->with('status', 'Email queued to resend to '.$user->email.'.');
    }

    /** Account status (clients.edit) and, with staff.manage, the role. */
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', Rule::in(['active', 'inactive', 'closed'])],
        ]);
        if ($data['role'] !== $user->role) {
            // Giving or taking staff access is a Team permission (roles are assigned at /{admin}/staff).
            abort_unless($request->user()->hasPermission('staff.manage'), 403, 'Your role cannot change staff access.');
        }
        if ($user->is($request->user()) && ($data['role'] !== $user->role || $data['status'] !== 'active')) {
            return back()->with('error', 'You cannot change your own access here.');
        }
        abort_unless(StaffAccess::mayChange($request->user(), $user), 403, 'Only an Administrator can change a staff account.');
        if (StaffAccess::needsAdministrator($request->user(), $user, $data['role'] === 'admin')) {
            return back()->with('error', StaffAccess::ADMIN_ONLY);
        }
        if ($user->isAdministrator() && ($data['role'] !== 'admin' || $data['status'] !== 'active') && User::activeAdministrators()->count() <= 1) {
            return back()->with('error', 'At least one active administrator must remain.');
        }
        $user->forceFill($data)->save();
        Audit::log('user.updated', $user, $data);

        return back()->with('status', 'Account updated.');
    }

    /**
     * Change a client's login email. Clients cannot do this themselves (owner rule): staff check identity first
     * (support PIN), then change it here. The old and new address stay in the audit log.
     */
    public function email(Request $request, User $user): RedirectResponse
    {
        abort_unless(StaffAccess::mayChange($request->user(), $user), 403, 'Only an Administrator can change a staff account.');
        $data = $request->validateWithBag('clientEmail', [
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'reason' => ['required', 'string', 'max:300'],
        ]);
        $old = $user->email;
        $new = strtolower(trim($data['email']));
        if ($new === $old) {
            return back()->with('status', 'The email is unchanged.');
        }
        $user->forceFill(['email' => $new, 'email_verified_at' => now()])->save();
        Audit::log('client.email_changed', $user, ['old_email' => $old, 'new_email' => $new, 'reason' => $data['reason']]);

        return redirect()->to(route('admin.clients.show', $user).'#security')->with('status', "Login email changed from {$old} to {$new}.");
    }

    /** Log in as client (owner 2026-12-19): staff open the client's own client area, e.g. to fix the billing address. */
    public function loginAs(Request $request, User $user): RedirectResponse
    {
        if (! \App\Support\Impersonation::canTarget($user)) {
            return back()->with('error', 'Only an open client account can be opened this way.');
        }
        \App\Support\Impersonation::start($request, $request->user(), $user);

        return redirect()->route('dashboard')->with('status', 'You are now signed in as '.$user->name.'.');
    }

    /** Switch a client's email two-step sign-in on or off (e.g. the client lost access to the mailbox). */
    public function twoFactor(Request $request, User $user, \App\Services\Auth\TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless(StaffAccess::mayChange($request->user(), $user), 403, 'Only an Administrator can change a staff account.');
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        $on = (bool) $data['enabled'];
        $user->forceFill(['email_two_factor_at' => $on ? ($user->email_two_factor_at ?? now()) : null])->save();
        if (! $on && ! $user->isStaff() && $user->hasTwoFactor()) {
            $twoFactor->disable($user); // an old authenticator-app setup would otherwise still lock the client out
        }
        Audit::log($on ? 'two_factor.email_enabled_by_staff' : 'two_factor.email_disabled_by_staff', $user, ['reason' => $data['reason'] ?? null]);

        return redirect()->to(route('admin.clients.show', $user).'#security')->with('status', $on ? 'Two-step sign-in switched on for this client.' : 'Two-step sign-in switched off for this client.');
    }
    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));

        return User::search($q) // name, email, company, GSTIN, phone, domain, client number, support PIN
            ->when($request->query('role'), fn ($query, $role) => $query->where('role', $role))
            ->when(in_array($request->query('status'), ['active', 'inactive', 'closed'], true), fn ($query) => $query->where('status', $request->query('status')))
            ->when($request->query('usage') === 'none', fn ($query) => $query->where('role', 'client')
                ->when(! $request->filled('status'), fn ($q) => $q->where('status', 'active')) // active accounts unless another Status is picked
                ->whereDoesntHave('services', fn ($s) => $s->where('status', 'active'))
                ->whereDoesntHave('domains', fn ($d) => $d->where('status', 'active')))
            ->when($request->query('usage') === 'using', fn ($query) => $query->where(fn ($w) => $w
                ->whereHas('services', fn ($s) => $s->where('status', 'active'))
                ->orWhereHas('domains', fn ($d) => $d->where('status', 'active'))))
            ->withCount(['services' => fn ($s) => $s->where('status', 'active'), 'domains' => fn ($d) => $d->where('status', 'active')])
            ->latest('id');
    }
}
