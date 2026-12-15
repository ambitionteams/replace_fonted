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
            return back()->withInput()->with('error', "{$domain->registrar?->label()} did not accept the nameservers: ".($domain->fresh()->sync_error ?: 'no reason given'));
        }
        $domain->forceFill(['nameservers' => $ns, 'ns_checked_at' => null])->save();

        return back()->with('status', "Nameservers of {$domain->name} updated at {$domain->registrar?->label()}: ".implode(', ', $ns).'. DNS can take up to 24 hours to update worldwide.');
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
        $registrar = $domain->registrar?->label() ?? 'The registrar';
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
        return Registrar::where('is_active', true)->orderBy('name')->get()->reject(fn (Registrar $r) => $r->isManual())->values();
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
