<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\DomainTld;
use App\Models\Registrar;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use App\Services\Registrars\DomainOperations;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Domain mapping (owner 2026-12-15). Every active domain with its client and registrar account, mapped or not.
 * Staff map a domain one by one: choose the client who owns it and the registrar account (API saved at Registrars)
 * that holds it; the registrar must confirm the domain (DomainOperations::sync) before it counts as mapped. A mapped
 * domain takes nameserver changes through the API, here and from the client area while it is active with us.
 * Staff can also add a domain bought straight at the registrar: it is created for the client and mapped the same way.
 */
class DomainMappingController extends Controller
{
    private const NS_RULE = 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i';

    public function __construct(private readonly DomainOperations $ops) {}

    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);
        $apiIds = $this->apiRegistrars()->pluck('id');
        $mapped = fn (Builder $q) => $q->whereNotNull('mapped_at')->whereIn('registrar_id', $apiIds);
        $base = Domain::where('status', 'active');

        $domains = Domain::with('user', 'registrar')->where('status', 'active')
            ->when(trim((string) $request->query('q')) !== '', function (Builder $w) use ($request) {
                $q = trim((string) $request->query('q'));
                $like = '%'.addcslashes(strtolower($q), '%_\\').'%';
                $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhereIn('user_id', User::query()->search($q)->select('id')));
            })
            ->when($request->query('mapped') === '1', $mapped)
            ->when($request->query('mapped') === '0', fn ($q) => $q->where(fn ($w) => $w->whereNull('mapped_at')->orWhereNull('registrar_id')->orWhereNotIn('registrar_id', $apiIds)))
            ->when($request->filled('registrar'), fn ($q) => $request->query('registrar') === 'none'
                ? $q->whereNull('registrar_id')
                : $q->where('registrar_id', (int) $request->query('registrar')))
            ->orderBy('name')
            ->paginate($perPage)->withQueryString();

        $mappedCount = $mapped((clone $base))->count();

        return view('admin.domains.mapping', [
            'domains' => $domains,
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'activeCount' => (clone $base)->count(),
            'mappedCount' => $mappedCount,
            'registrars' => Registrar::orderBy('name')->get(),
            'apiRegistrars' => $this->apiRegistrars(),
        ]);
    }

    public function show(Request $request, Domain $domain): View
    {
        $domain->loadMissing('user', 'registrar');
        $find = trim((string) $request->query('find'));
        $chosen = $request->filled('client') ? User::where('role', 'client')->find((int) $request->query('client')) : null;

        return view('admin.domains.map', [
            'domain' => $domain,
            'client' => $chosen ?? $domain->user,
            'clientChanged' => $chosen !== null && $chosen->id !== $domain->user_id,
            'find' => $find,
            'matches' => $find !== '' ? User::where('role', 'client')->search($find)->orderBy('name')->limit(20)->get() : collect(),
            'apiRegistrars' => $this->apiRegistrars(),
            'preselect' => $request->query('registrar'),
            'apiModules' => $this->apiModules(),
            'newModule' => array_key_exists((string) $request->query('new_account'), $this->apiModules()) ? (string) $request->query('new_account') : null,
            'mapped' => $this->ops->isMapped($domain),
            'defaultNameservers' => $domain->expectedNameservers(),
        ]);
    }

    public function map(Request $request, Domain $domain): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'client')],
            'registrar_id' => ['required', 'integer', Rule::in($this->apiRegistrars()->pluck('id')->all())],
        ], ['registrar_id.in' => 'Choose a registrar whose API is saved and switched on (Registrars page).']);

        $before = ['user_id' => $domain->user_id, 'registrar_id' => $domain->registrar_id];
        $domain->forceFill(['user_id' => (int) $data['user_id'], 'registrar_id' => (int) $data['registrar_id'], 'sync_error' => null])->save();

        return $this->confirm($domain, $request->user(), $before);
    }

    public function store(Request $request, BillingService $billing, PricingService $pricing): RedirectResponse
    {
        $data = $request->validateWithBag('add', [
            'name' => ['required', 'string', 'max:253', 'regex:/^(?:https?:\/\/)?(?:www\.)?([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\/?$/i'],
            'email' => ['required', 'email', Rule::exists('users', 'email')->where('role', 'client')],
            'registrar_id' => ['required', 'integer', Rule::in($this->apiRegistrars()->pluck('id')->all())],
        ], [
            'name.regex' => 'Enter a domain like example.com.',
            'email.exists' => 'No client account has this email. Create the client first, then map the domain.',
            'registrar_id.in' => 'Choose a registrar whose API is saved and switched on (Registrars page).',
        ]);

        $name = strtolower(preg_replace('~^(?:https?://)?(?:www\.)?~i', '', rtrim($data['name'], '/')));
        if ($existing = Domain::where('name', $name)->whereNotIn('status', ['cancelled', 'expired'])->first()) {
            return redirect()->route('admin.domains.mapping.show', $existing)->with('error', "{$name} is already here: map it on this page.");
        }
        $user = User::where('role', 'client')->where('email', $data['email'])->firstOrFail();
        $tld = $this->tldOf($name);
        $currency = $user->wallet_currency ?: $billing->currencyFor($user);

        $domain = Domain::create([
            'user_id' => $user->id,
            'name' => $name,
            'tld' => $tld,
            'status' => 'active',
            'currency' => $currency,
            'recurring_amount' => (float) ($pricing->tldPrice($tld, 'renew', $currency) ?? 0),
            'auto_renew' => true,
            'registrar_id' => (int) $data['registrar_id'],
            'registered_at' => now()->startOfDay(),
        ]);
        Audit::log('domain.added_by_mapping', $domain, ['user_id' => $user->id, 'registrar_id' => $domain->registrar_id]);

        return $this->confirm($domain, $request->user(), ['user_id' => null, 'registrar_id' => null]);
    }

    public function nameservers(Request $request, Domain $domain): RedirectResponse
    {
        if (! $this->ops->isMapped($domain)) {
            return back()->with('error', "Map {$domain->name} first: nameservers go to the registrar only on a mapped domain.");
        }
        $data = $request->validateWithBag('ns', [
            'ns' => ['required', 'array', 'min:2', 'max:4'],
            'ns.*' => ['nullable', 'string', 'max:253', self::NS_RULE],
        ], ['ns.*.regex' => 'Enter a hostname like ns1.example.com.']);
        $ns = array_values(array_unique(array_map('strtolower', array_filter($data['ns']))));
        if (count($ns) < 2) {
            return back()->withErrors(['ns' => 'Enter at least two different nameservers.'], 'ns')->withInput();
        }

        [$ok] = $this->ops->setNameservers($domain, $ns);
        if (! $ok) {
            return back()->withInput()->with('error', "{$domain->registrar?->accountLabel()} did not accept the nameservers: ".($domain->fresh()->sync_error ?: 'no reason given'));
        }
        $domain->forceFill(['nameservers' => $ns, 'ns_checked_at' => null])->save();
        app(\App\Services\Registrars\DomainOperations::class)->settleNameserverRequest($domain);

        return back()->with('status', "Nameservers of {$domain->name} updated at {$domain->registrar?->accountLabel()}: ".implode(', ', $ns).'. DNS can take up to 24 hours to update worldwide.');
    }

    /**
     * Adds another registrar account right from the map page (owner 2026-12-15: domains sit in many accounts).
     * The API is tested before it is saved; "save anyway" keeps it when the test cannot pass yet (IP not allowed…).
     * Keys are encrypted, never echoed back, and redacted in the audit log.
     */
    public function account(Request $request, Domain $domain): RedirectResponse
    {
        $modules = $this->apiModules();
        $module = (string) $request->input('module');
        $rules = ['module' => ['required', Rule::in(array_keys($modules))], 'account_name' => ['required', 'string', 'max:60']];
        foreach (($modules[$module]['fields'] ?? []) as $key => [$label, $secret]) {
            $rules["credentials.{$key}"] = [$secret ? 'required' : 'nullable', 'string', 'max:500'];
        }
        $back = fn () => redirect()->to(route('admin.domains.mapping.show', [$domain, 'new_account' => $module]).'#add-account')
            ->withInput($request->only('module', 'account_name'));
        $validator = validator($request->all(), $rules, [], ['account_name' => 'account name']);
        if ($validator->fails()) {
            return $back()->withErrors($validator, 'account');
        }
        $name = trim((string) $request->input('account_name'));
        if (Registrar::where('module', $module)->where('name', $name)->exists()) {
            return $back()->withErrors(['account_name' => "A {$modules[$module]['label']} account named “{$name}” is already saved: choose it in the list."], 'account');
        }

        $credentials = [];
        foreach (array_keys($modules[$module]['fields'] ?? []) as $key) {
            $credentials[$key] = trim((string) $request->input("credentials.{$key}", ''));
        }
        $registrar = new Registrar(['module' => $module, 'name' => $name, 'credentials' => $credentials,
            'sandbox' => $request->boolean('sandbox'), 'is_active' => true, 'is_default' => false]);
        $test = $this->ops->driver($registrar)->testConnection();
        if (! $test['ok'] && ! $request->boolean('save_anyway')) {
            return $back()->withErrors(['module' => "The API did not connect, so the account was not saved: {$test['message']} Fix the details, or tick “Save anyway”."], 'account');
        }
        $registrar->save();
        Audit::log('registrar.account_added', $registrar, ['module' => $module, 'name' => $name, 'from' => 'domain_mapping', 'tested' => $test['ok']]);

        return redirect()->route('admin.domains.mapping.show', [$domain, 'registrar' => $registrar->id])->with($test['ok'] ? 'status' : 'error',
            "{$registrar->accountLabel()} saved".($test['ok'] ? ": {$test['message']}" : " without a working connection: {$test['message']}").' It is chosen below: press Map domain.');
    }

    /**
     * Edits the chosen account's API details right on the map page (owner 2026-12-16): pick the account, its user
     * name / IP show filled in, secrets stay blank (blank = keep). "Test" checks the typed details without saving;
     * "Save" saves them and tests at once. Keys are never echoed back and are redacted in the audit log.
     */
    public function updateAccount(Request $request, Domain $domain, Registrar $registrar): RedirectResponse
    {
        abort_if($registrar->isManual() || ! isset($this->apiModules()[$registrar->module]), 404);
        $fields = $this->apiModules()[$registrar->module]['fields'] ?? [];
        $rules = ['account_name' => ['nullable', 'string', 'max:60'], 'intent' => ['required', Rule::in(['test', 'save'])]];
        foreach ($fields as $key => $field) {
            $rules["credentials.{$key}"] = ['nullable', 'string', 'max:500'];
        }
        $back = fn () => redirect()->to(route('admin.domains.mapping.show', array_filter([$domain, 'registrar' => $registrar->id, 'client' => $request->input('client')])).'#reg-details');
        $validator = validator($request->all(), $rules);
        if ($validator->fails()) {
            return $back()->withErrors($validator, 'regedit')->withInput($request->except('credentials'));
        }

        $credentials = $registrar->credentials ?? [];
        foreach ($fields as $key => [$label, $secret]) {
            $value = trim((string) $request->input("credentials.{$key}", ''));
            if ($value !== '' || ! $secret) {
                $credentials[$key] = $value; // secrets: blank keeps the stored value
            }
        }
        foreach ($fields as $key => [$label, $secret]) {
            if ($secret && blank($credentials[$key] ?? null)) {
                return $back()->withErrors(["credentials.{$key}" => "Enter the {$label}."], 'regedit')->withInput($request->except('credentials'));
            }
        }

        $candidate = (clone $registrar)->forceFill(['credentials' => $credentials, 'sandbox' => $request->boolean('sandbox')]);
        $test = $this->ops->driver($candidate)->testConnection();

        if ($request->input('intent') === 'test') {
            Audit::log('registrar.tested', $registrar, ['ok' => $test['ok'], 'from' => 'domain_mapping']);
            $typedSecret = collect($fields)->contains(fn ($f, $key) => $f[1] && filled($request->input("credentials.{$key}")));

            return $back()->withInput($request->except('credentials') + ['credentials' => collect($request->input('credentials', []))->only(collect($fields)->reject(fn ($f) => $f[1])->keys())->all()])
                ->with($test['ok'] ? 'status' : 'error', $registrar->accountLabel().': '.$test['message'].($test['ok'] ? ($typedSecret ? ' Not saved yet: type the key again and press Save details.' : ' Not saved yet: press Save details to keep these details.') : ''));
        }

        $name = trim((string) $request->input('account_name'));
        if ($name !== '' && $name !== $registrar->name && Registrar::where('module', $registrar->module)->where('name', $name)->whereKeyNot($registrar->id)->exists()) {
            return $back()->withErrors(['account_name' => "Another {$registrar->label()} account is already named “{$name}”."], 'regedit')->withInput($request->except('credentials'));
        }
        $registrar->fill(['credentials' => $credentials, 'sandbox' => $request->boolean('sandbox')] + ($name !== '' ? ['name' => $name] : []))->save();
        Audit::log('registrar.updated', $registrar, ['module' => $registrar->module, 'from' => 'domain_mapping', 'tested' => $test['ok']]);

        return $back()->with($test['ok'] ? 'status' : 'error', $registrar->accountLabel().' saved. '.($test['ok'] ? 'Connection works: '.$test['message'].' Now press Map domain.' : 'But the API did not connect: '.$test['message']));
    }

    /** Reads the domain's nameservers from public DNS now (before or after mapping). */
    public function check(Domain $domain, \App\Services\Domains\NameserverCheck $check): RedirectResponse
    {
        $status = $check->check($domain);
        $live = (array) $domain->fresh()->ns_live;

        return back()->with('status', $live
            ? "Live nameservers of {$domain->name}: ".implode(', ', $live).' ('.(\App\Services\Domains\NameserverCheck::LABELS[$status][0] ?? $status).').'
            : "{$domain->name} has no nameservers on public DNS right now.");
    }

    public function unmap(Domain $domain): RedirectResponse
    {
        $domain->forceFill(['mapped_at' => null, 'mapped_by' => null])->save();
        Audit::log('domain.unmapped', $domain, ['registrar_id' => $domain->registrar_id]);

        return back()->with('status', "{$domain->name} is no longer mapped. The client cannot change its nameservers until it is mapped again.");
    }

    /** Asks the registrar for the domain; mapped only when it answers (the domain is in that account). */
    private function confirm(Domain $domain, User $staff, array $before): RedirectResponse
    {
        $domain->refresh();
        [$ok] = $this->ops->sync($domain);
        $domain->refresh();
        $registrar = $domain->registrar?->accountLabel() ?? 'The registrar';
        if (! $ok) {
            $domain->forceFill(['mapped_at' => null, 'mapped_by' => null])->save();
            Audit::log('domain.map_failed', $domain, $before + ['registrar_id_new' => $domain->registrar_id, 'error' => $domain->sync_error]);

            return redirect()->route('admin.domains.mapping.show', $domain)->with('error',
                "{$registrar} did not confirm {$domain->name}, so it is not mapped: ".($domain->sync_error ?: 'no answer').'. Check that the domain is in this registrar account and that the API key and allowed IP are right.');
        }

        $domain->forceFill(['mapped_at' => now(), 'mapped_by' => $staff->id, 'ns_checked_at' => null])->save();
        Audit::log('domain.mapped', $domain, [
            'user_from' => $before['user_id'], 'user_to' => $domain->user_id,
            'registrar_from' => $before['registrar_id'], 'registrar_to' => $domain->registrar_id,
        ]);

        return redirect()->route('admin.domains.mapping.show', $domain)->with('status',
            "{$domain->name} is mapped to {$domain->user?->email} at {$registrar}. Expiry and nameservers were read from the registrar; the client can now change nameservers from the client area.");
    }

    /** Registrar accounts that can map a domain: switched on, with an API (not a manual module). */
    private function apiRegistrars(): Collection
    {
        return Registrar::where('is_active', true)->orderBy('module')->orderBy('id')->get()->reject(fn (Registrar $r) => $r->isManual())->values();
    }

    /** Registrar modules with an API driver (accounts of these can map domains). */
    private function apiModules(): array
    {
        return array_filter(Registrar::modules(), fn ($m) => empty($m['manual']) && ! empty($m['class']));
    }

    /** The longest extension we know (co.in before in), else everything after the first dot. */
    private function tldOf(string $name): string
    {
        $known = DomainTld::pluck('tld')->sortByDesc(fn ($t) => strlen($t));
        foreach ($known as $tld) {
            if (str_ends_with($name, '.'.$tld)) {
                return $tld;
            }
        }

        return substr($name, strpos($name, '.') + 1);
    }
}
