<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MassMailMessage;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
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
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('client.exported', null, ['filters' => $request->only(['q', 'role', 'status', 'usage'])]);

        // Never export passwords, 2FA secrets, or support PINs in CSV spreadsheets.
        return AdminTable::streamCsv(
            ($request->query('usage') === 'none' ? 'clients-no-active-service-' : 'clients-').now()->format('Y-m-d').'.csv',
            [
                'Client #', 'Name', 'Email', 'Company', 'Phone', 'Account Type', 'GSTIN',
                'Location', 'Role', 'Status', 'Active Services', 'Active Domains',
                'Wallet Balance', 'Wallet Currency', 'Joined',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $client) {
                    yield [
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
                    ];
                }
            }
        );
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['activate', 'deactivate', 'close'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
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
            if ($client->is($request->user())) {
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
            $msg .= " {$skipped} skipped (self or last active administrator protected).";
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

    public function show(User $user): View
    {
        $emailLogs = $user->emailLogs()->with('sentBy:id,name')->latest('id')->limit(30)->get();
        $activityLogs = AuditLog::with('user:id,name')
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhere(fn ($s) => $s->where('subject_type', (new User)->getMorphClass())->where('subject_id', $user->id)))
            ->latest('id')
            ->limit(30)
            ->get();

        return view('admin.clients.show', [
            'client' => $user->load(['services' => fn ($q) => $q->latest(), 'domains' => fn ($q) => $q->latest()]),
            'invoices' => $user->invoices()->latest('id')->limit(20)->get(),
            'tickets' => $user->tickets()->latest('id')->limit(10)->get(),
            'emailLogs' => $emailLogs,
            'activityLogs' => $activityLogs,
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
        abort_if($user->isStaff() && ! $request->user()->hasPermission('staff.manage'), 403, 'Your role cannot change a staff email.');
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

    /** Switch a client's email two-step sign-in on or off (e.g. the client lost access to the mailbox). */
    public function twoFactor(Request $request, User $user, \App\Services\Auth\TwoFactor $twoFactor): RedirectResponse
    {
        abort_if($user->isStaff() && ! $request->user()->hasPermission('staff.manage'), 403, 'Your role cannot change staff sign-in.');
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
