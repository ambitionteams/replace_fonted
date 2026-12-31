<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\Orders\OrderGate;
use App\Services\Domains\NameserverCheck;
use App\Services\Registrars\DomainOperations;
use App\Services\Registrars\EppRequests;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * WHMCS-grade admin domains manager: scalable paginated table, filters, bulk actions, CSV/Excel export,
 * dedicated /admin/domains/{domain} management screen, manual queue, EPP requests, and registrar API sync.
 */
class DomainController extends Controller
{
    public const PER_PAGE_OPTIONS = [25, 50, 100, 250];

    public function index(Request $request, ?array $shownEpp = null): View
    {
        $perPage = (int) $request->query('per_page', 25);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = 25;
        }

        $domains = $this->filteredQuery($request)->paginate($perPage)->withQueryString();
        $actionQueue = $domains->getCollection()
            ->filter(fn (Domain $d) => $d->pending_action || $d->manual_task || $d->hasOpenEppRequest() || filled($d->sync_error) || (($shownEpp['id'] ?? null) === $d->id))
            ->values();

        return view('admin.domains', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'domains' => $domains,
            'actionQueue' => $actionQueue,
            'totalCount' => Domain::count(),
            'activeCount' => Domain::where('status', 'active')->count(),
            'expiring30' => Domain::where('status', 'active')
                ->whereBetween('expires_at', [now()->startOfDay(), now()->addDays(30)->endOfDay()])
                ->count(),
            'mappedCount' => Domain::where('status', 'active')->whereNotNull('mapped_at')->whereNotNull('registrar_id')->count(),
            'waiting' => Domain::whereNotNull('pending_action')->count(),
            'tasks' => Domain::whereNotNull('manual_task')->count(),
            'eppRequests' => Domain::whereNotNull('epp_requested_at')->count(),
            'nsCounts' => Domain::whereNotNull('ns_status')->selectRaw('ns_status, count(*) as n')->groupBy('ns_status')->pluck('n', 'ns_status')->all(),
            'whmcsPending' => Domain::whereNotNull('legacy_whmcs_domain_id')->whereIn('status', ['pending', 'pending_transfer'])->count(),
            'registrars' => Registrar::orderBy('name')->get(),
            'shownEpp' => $shownEpp,
        ]);
    }

    /** Owner 2026-12-18: delete a domain that is not active (cancelled, expired, transferred away, unused pending...). */
    public function destroy(Domain $domain): RedirectResponse
    {
        if (! $domain->canBeDeleted()) {
            return back()->with('error', 'An active domain cannot be deleted. Change its status first if it is really gone.');
        }
        $meta = ['id' => $domain->id, 'client' => $domain->user_id, 'name' => $domain->name, 'status' => $domain->status];
        $userId = $domain->user_id;
        $domain->delete();
        Audit::log('domain.deleted', null, $meta);

        return $userId
            ? redirect()->route('admin.clients.show', $userId)->with('status', $meta['name'].' deleted.')
            : redirect()->route('admin.domains')->with('status', $meta['name'].' deleted.');
    }

    /**
     * Owner 2026-12-18: a domain swapped for another one (the client's choice was taken before we could register it).
     * Its invoice lines (paid or not) and the hosting ordered with it in the same order follow the new name. Amounts never change.
     *
     * @return array{invoice_items: int, services: int}
     */
    private function followRename(Domain $domain, string $oldName): array
    {
        $services = $domain->order_id
            ? \App\Models\Service::where('order_id', $domain->order_id)->where('user_id', $domain->user_id)->where('domain', $oldName)->get()
            : collect();
        foreach ($services as $service) {
            $service->forceFill(['domain' => $domain->name])->save();
        }
        $items = \App\Models\InvoiceItem::where('domain_id', $domain->id)
            ->when($services->isNotEmpty(), fn ($q) => $q->orWhereIn('service_id', $services->pluck('id')))->get();
        $changed = 0;
        foreach ($items as $item) {
            $text = str_ireplace($oldName, $domain->name, (string) $item->description);
            if ($text !== $item->description) {
                $item->forceFill(['description' => $text])->save();
                $changed++;
            }
        }

        return ['invoice_items' => $changed, 'services' => $services->count()];
    }

    /** Longest extension we sell that the name ends with (co.in before in), else everything after the first dot. */
    private static function tldOf(string $name): string
    {
        $known = \App\Models\DomainTld::pluck('tld')->map(fn ($t) => ltrim((string) $t, '.'))
            ->filter(fn ($t) => str_ends_with($name, '.'.$t))->sortByDesc(fn ($t) => strlen($t))->first();

        return $known ?: substr($name, strpos($name, '.') + 1);
    }

    public function show(Domain $domain, ?array $shownEpp = null): View
    {
        $domain->loadMissing('user', 'registrar', 'dnsProvider');

        return view('admin.domains.show', [
            'domain' => $domain,
            'registrars' => Registrar::orderBy('name')->get(),
            'apiRegistrar' => app(DomainOperations::class)->apiRegistrarFor($domain),
            'defaultNameservers' => array_values(config('billing.nameservers')),
            'logs' => AuditLog::with('user')
                ->where('subject_type', Domain::class)
                ->where('subject_id', $domain->id)
                ->latest('id')
                ->take(20)
                ->get(),
            'shownEpp' => $shownEpp,
        ]);
    }

    public function update(Request $request, Domain $domain, DomainOperations $ops): RedirectResponse
    {
        $request->merge(['name' => strtolower(trim((string) $request->input('name', $domain->name)))]);
        $data = $request->validate([
            // Owner 2026-12-18: like WHMCS, staff can correct the name (e.g. the client's choice was taken and swapped for another).
            'name' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,32}$/', function ($attribute, $value, $fail) use ($request, $domain) {
                // A new name must be free of any record; the name it already has only of another live one (a cancelled order of the same
                // name never blocks saving the live domain).
                $taken = $value !== $domain->name ? Domain::where('name', (string) $value)->whereKeyNot($domain->id)->exists()
                    : ! in_array($request->input('status'), ['cancelled', 'expired'], true) && Domain::held((string) $value, $domain->id)->exists();
                if ($taken) {
                    $fail("{$value} is already on another account or order with us.");
                }
            }],
            'registrar_id' => ['nullable', 'integer', Rule::exists('registrars', 'id')],
            'status' => ['required', Rule::in(['active', 'pending', 'pending_transfer', 'expired', 'cancelled'])],
            'registered_at' => ['nullable', 'date', 'after:1980-01-01', 'before:2038-01-01'], // the column holds dates up to January 2038
            'expires_at' => ['nullable', 'date', 'after:1980-01-01', 'before:2038-01-01'],
            'first_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'recurring_amount' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'registrar_lock' => ['nullable', 'boolean'],
        ]);

        if ($data['status'] === 'active' && $domain->status !== 'active' && ($blocked = OrderGate::reason($domain))) {
            return back()->withInput()->with('error', $blocked);
        }

        $newLock = $request->boolean('registrar_lock');
        $lockWarning = null;
        if ($domain->registrar_lock !== $newLock && $domain->status === 'active') {
            [$lockOk, $lockMsg] = $ops->setLock($domain, $newLock);
            if (! $lockOk) {
                $lockWarning = $lockMsg;
            }
        }

        $oldName = $domain->name;
        $domain->forceFill([
            'name' => $data['name'],
            'tld' => $data['name'] === $oldName ? $domain->tld : self::tldOf($data['name']),
            'registrar_id' => ($data['registrar_id'] ?? null) ?: null,
            'status' => $data['status'],
            'registered_at' => filled($data['registered_at'] ?? null) ? Carbon::parse($data['registered_at'])->startOfDay() : null,
            'expires_at' => filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->startOfDay() : null,
            'first_payment_amount' => filled($data['first_payment_amount'] ?? null) ? round((float) $data['first_payment_amount'], 2) : null,
            'recurring_amount' => round((float) $data['recurring_amount'], 2),
            'registrar_lock' => $newLock,
        ]);
        $renamed = $domain->isDirty('name');
        if ($domain->isDirty('registrar_id') || $domain->isDirty('name')) {
            $domain->mapped_at = null; // another registrar or name: map it again at Domain mapping
        }
        $domain->save();
        if ($renamed) {
            $followed = $this->followRename($domain, $oldName);
            Audit::log('domain.renamed', $domain, ['from' => $oldName, 'to' => $domain->name] + $followed);
        }

        Audit::log('domain.admin_updated', $domain, [
            'status' => $domain->status,
            'registrar_id' => $domain->registrar_id,
            'registrar_lock' => $domain->registrar_lock,
            'recurring_amount' => (float) $domain->recurring_amount,
        ]);

        if ($lockWarning) {
            return back()->with('error', "{$domain->name}: details saved, but registrar lock failed: {$lockWarning}");
        }

        return back()->with('status', "{$domain->name}: domain details saved.".($renamed ? " Renamed from {$oldName}: its invoices and the hosting ordered with it now show the new name (amounts unchanged)." : ''));
    }

    public function action(Request $request, Domain $domain, DomainOperations $ops, EppRequests $epp): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in([
                'sync', 'mark_active', 'mark_renewed', 'task_done', 'expiry', 'api_purchase',
                'epp_sent', 'nameservers', 'toggle_lock', 'check_ns',
            ])],
            'registrar_id' => ['nullable', 'integer', Rule::exists('registrars', 'id')],
            'expires_at' => ['required_if:action,expiry', 'required_if:action,mark_active', 'nullable', 'date', 'after:1980-01-01', 'before:2038-01-01'],
            'ns' => ['nullable', 'string', 'max:1100'],
            'ns_list' => ['nullable', 'array', 'max:4'],
            'ns_list.*' => ['nullable', 'string', 'max:253'],
        ]);

        $expires = filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->startOfDay() : null;
        $rawNs = ! empty($data['ns_list'])
            ? $data['ns_list']
            : (preg_split('/[\s,]+/', (string) ($data['ns'] ?? '')) ?: []);
        $ns = array_values(array_unique(array_filter(array_map(fn ($n) => strtolower(trim((string) $n)), $rawNs))));

        if ($data['action'] === 'nameservers' && (count($ns) < 2 || count($ns) > 4
            || array_filter($ns, fn ($n) => ! preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $n)))) {
            return back()->with('error', "{$domain->name}: enter two to four nameserver hostnames like ns1.example.com.");
        }

        if (in_array($data['action'], ['mark_active', 'mark_renewed', 'api_purchase'], true) && $domain->status !== 'active' && ($blocked = OrderGate::reason($domain))) {
            return back()->with('error', $blocked);
        }
        if ($data['action'] === 'mark_active' && Domain::held($domain->name, $domain->id)->exists()) {
            return back()->with('error', "{$domain->name} is already on another account or order with us, so this record cannot become active.");
        }

        [$ok, $message] = match ($data['action']) {
            'sync' => $ops->sync($domain),
            'mark_active' => [true, $ops->markActive($domain, isset($data['registrar_id']) ? Registrar::find($data['registrar_id']) : null, $expires)],
            'mark_renewed' => $domain->pending_action === 'renew' || $domain->status === 'expired'
                ? [true, $ops->markRenewed($domain, $expires)]
                : [false, 'There is no paid renewal waiting for this domain.'],
            'task_done' => [true, $ops->clearManualTask($domain)],
            'api_purchase' => $ops->purchaseNow($domain),
            'expiry' => [(bool) $domain->forceFill(['expires_at' => $expires])->save(), null],
            'epp_sent' => $epp->markSent($domain, $request->user()) ? [true, null] : [false, 'There is no open EPP code request for this domain.'],
            'nameservers' => $this->setNameservers($ops, $domain, $ns),
            'toggle_lock' => $this->toggleLock($ops, $domain),
            'check_ns' => [true, 'live nameservers checked. '.NameserverCheck::LABELS[app(NameserverCheck::class)->check($domain)][0].': '.(implode(', ', (array) $domain->ns_live) ?: 'public DNS gives no nameservers')],
        };
        Audit::log('domain.admin_'.$data['action'], $domain, ['ok' => $ok]);

        if ($ok && $data['action'] === 'nameservers') {
            [$changed, $message] = $ops->nameserverResult($domain, $ns);

            return back()->with($changed ? 'status' : 'warning', "{$domain->name}: {$message}");
        }

        $done = [
            'sync' => 'synced from the registrar',
            'mark_active' => 'marked active',
            'mark_renewed' => 'marked renewed',
            'task_done' => 'task marked done',
            'api_purchase' => 'placed at the registrar. '.$message,
            'expiry' => 'expiry date saved',
            'epp_sent' => 'EPP code request closed',
            'toggle_lock' => 'registrar lock turned '.($domain->fresh()->registrar_lock ? 'on' : 'off'),
            'check_ns' => (string) $message,
        ][$data['action']];

        return back()->with($ok ? 'status' : 'error', $ok ? "{$domain->name}: ".rtrim($done, '.').'.' : "{$domain->name}: ".($message ?? $domain->fresh()->sync_error));
    }

    /** Bulk actions on ticked domains (domain list and the order page). */
    public const BULK_ACTIONS = [
        'mark_active' => 'Mark active (registered by hand)',
        'cancel' => 'Cancel domains',
        'delete' => 'Delete domains (not active)',
        'lock_on' => 'Lock domains',
        'lock_off' => 'Unlock domains',
        'sync' => 'Sync with registrar',
        'check_ns' => 'Check live nameservers',
    ];

    public function bulk(Request $request, DomainOperations $ops): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(array_keys(self::BULK_ACTIONS))],
            'ids' => ['required', 'array', 'min:1', 'max:250'],
            'ids.*' => ['integer', Rule::exists('domains', 'id')],
        ], ['ids.required' => 'Tick at least one domain first.']);

        $action = $data['bulk_action'];
        $domains = Domain::with('registrar')->whereIn('id', $data['ids'])->get();
        $okCount = 0;
        $failCount = 0;
        $skipped = [];

        foreach ($domains as $domain) {
            $ok = match ($action) {
                'lock_on' => $this->applyLock($ops, $domain, true),
                'lock_off' => $this->applyLock($ops, $domain, false),
                'sync' => $ops->sync($domain)[0],
                'check_ns' => (bool) app(NameserverCheck::class)->check($domain),
                'mark_active' => $this->bulkMarkActive($ops, $domain),
                'cancel' => $this->bulkCancel($domain),
                'delete' => $this->bulkDelete($domain),
            };
            if ($ok) {
                $okCount++;
            } else {
                $failCount++;
                $skipped[] = $domain->name;
            }
        }

        Audit::log('domain.bulk_action', null, [
            'action' => $action,
            'selected' => $domains->count(),
            'succeeded' => $okCount,
            'failed' => $failCount,
        ]);

        $noun = str('domain')->plural($okCount);
        $msg = match ($action) {
            'mark_active' => "Marked {$okCount} {$noun} active.",
            'cancel' => "Cancelled {$okCount} {$noun}.",
            'delete' => "Deleted {$okCount} {$noun}.",
            default => "Updated {$okCount} {$noun}.",
        };
        if ($failCount > 0) {
            $why = match ($action) {
                'mark_active' => 'already active, its order is not accepted yet, or waiting for a renewal (use Mark renewed)',
                'cancel' => 'already cancelled',
                'delete' => 'active domains cannot be deleted: cancel them first',
                default => 'see registrar errors',
            };
            $list = implode(', ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? ' and '.(count($skipped) - 10).' more' : '');
            $msg .= " {$failCount} skipped ({$why}): {$list}.";
        }

        return back()->with($okCount > 0 ? 'status' : 'error', $msg);
    }

    /** Registered or transferred by hand: active with its registrar, expiry kept if still ahead, else today + the paid years. */
    private function bulkMarkActive(DomainOperations $ops, Domain $domain): bool
    {
        if ($domain->status === 'active' || $domain->pending_action === 'renew' || OrderGate::reason($domain)
            || Domain::held($domain->name, $domain->id)->exists()) {
            return false;
        }
        $expires = $domain->expires_at && $domain->expires_at->isFuture()
            ? $domain->expires_at->copy()->startOfDay()
            : now()->startOfDay()->addYears(max(1, (int) ($domain->pending_years ?: 1)));
        $ops->markActive($domain, $domain->registrar, $expires);

        return true;
    }

    /** Like WHMCS: only the status changes (no registrar call); the domain team's waiting task is cleared. */
    private function bulkCancel(Domain $domain): bool
    {
        if ($domain->status === 'cancelled') {
            return false;
        }
        $was = $domain->status;
        $domain->forceFill([
            'status' => 'cancelled', 'pending_action' => null, 'pending_years' => null, 'pending_since' => null,
        ])->save();
        Audit::log('domain.cancelled', $domain, ['name' => $domain->name, 'was' => $was, 'via' => 'bulk']);

        return true;
    }

    private function bulkDelete(Domain $domain): bool
    {
        if (! $domain->canBeDeleted()) {
            return false;
        }
        $meta = ['id' => $domain->id, 'client' => $domain->user_id, 'name' => $domain->name, 'status' => $domain->status, 'via' => 'bulk'];
        $domain->delete();
        Audit::log('domain.deleted', null, $meta);

        return true;
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request)->with('dnsProvider');
        Audit::log('domain.exported', null, ['filters' => $request->only(['q', 'status', 'registrar', 'mapped', 'expiring', 'from', 'to', 'tasks', 'epp', 'errors', 'ns', 'whmcs_pending', 'registered_from', 'registered_to', 'tld'])]);

        $from = $this->day($request, 'from');
        $to = $this->day($request, 'to');
        $filename = ($from || $to)
            ? 'domain-renewals-'.($from?->format('Y-m-d') ?? 'start').'-to-'.($to?->format('Y-m-d') ?? 'end').'.csv'
            : 'domains-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel opens Rupee/Unicode characters cleanly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ID', 'Domain', 'TLD', 'Client #', 'Client Name', 'Client Email', 'Client Phone', 'Registrar', 'Status',
                'Registered Date', 'Expiry Date', 'Registrar Lock', 'First Payment',
                'Recurring Amount', 'Currency', 'Nameservers', 'DNS Provider', 'Pending Action', 'Live Nameservers', 'Nameserver Check', 'Checked At',
            ], ',', '"', '');

            foreach ($query->cursor() as $domain) {
                fputcsv($out, array_map(fn ($v) => $this->csvSafe($v), [
                    $domain->id,
                    $domain->name,
                    $domain->tld,
                    $domain->user?->client_number ? '#'.$domain->user->client_number : '',
                    $domain->user?->name ?? '',
                    $domain->user?->email ?? '',
                    $domain->user?->phone ?? '',
                    $domain->registrar?->label() ?? 'Manual',
                    $domain->status,
                    $domain->registered_at?->toDateString() ?? '',
                    $domain->expires_at?->toDateString() ?? '',
                    $domain->registrar_lock ? 'On' : 'Off',
                    $domain->first_payment_amount !== null ? number_format((float) $domain->first_payment_amount, 2, '.', '') : '',
                    number_format((float) $domain->recurring_amount, 2, '.', ''),
                    $domain->currency,
                    implode(', ', (array) ($domain->nameservers ?: $domain->expectedNameservers())),
                    $domain->dnsProvider?->name ?? '',
                    $domain->pending_action ?? '',
                    implode(', ', (array) $domain->ns_live),
                    $domain->ns_status ? NameserverCheck::LABELS[$domain->ns_status][0] : 'Not checked yet',
                    $domain->ns_checked_at?->toDateTimeString() ?? '',
                ]), ',', '"', '');
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Domain team: fetch the EPP code from the registrar API (or the code on file for a registrar without one) and show it
     * once, in this response only: never flashed, stored or logged.
     */
    public function epp(Request $request, Domain $domain, DomainOperations $ops): Response|RedirectResponse
    {
        if ($ops->hasApi($domain)) {
            [$ok, $message, $code] = $ops->eppCode($domain);
        } else {
            [$ok, $message, $code] = $domain->epp_code
                ? [true, null, $domain->epp_code]
                : [false, 'This registrar has no API here: get the code from the registrar panel and email it to the client.', null];
        }
        Audit::log('domain.epp_fetched', $domain, ['ok' => $ok && $code, 'source' => $ops->hasApi($domain) ? 'registrar' : 'on_file']);

        if (! $ok || ! $code) {
            return back()->with('error', "{$domain->name}: ".($message ?? 'The registry did not return a code.'));
        }

        $shown = ['id' => $domain->id, 'code' => $code];
        $view = $request->input('from') === 'show'
            ? $this->show($domain, $shown)
            : $this->index($request->duplicate(['q' => $domain->name]), $shown);

        return response($view)->header('Cache-Control', 'no-store, private');
    }

    /** A Y-m-d date from the query string, or null when blank or not a date. */
    private function day(Request $request, string $key): ?\Illuminate\Support\Carbon
    {
        $value = trim((string) $request->query($key));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));
        $qLower = strtolower($q);
        $clientNo = ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : null;
        $work = fn ($w) => $w->whereNotNull('pending_action')->orWhereNotNull('manual_task')->orWhereNotNull('epp_requested_at');

        return Domain::with('user', 'registrar')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('registrar'), function ($query, $reg) {
                $reg === 'none' ? $query->whereNull('registrar_id') : $query->where('registrar_id', (int) $reg);
            })
            ->when($request->query('mapped') === '1', fn ($query) => $query->whereNotNull('mapped_at')->whereNotNull('registrar_id'))
            ->when($request->query('mapped') === '0', fn ($query) => $query->where(fn ($w) => $w->whereNull('mapped_at')->orWhereNull('registrar_id')))
            ->when($request->query('expiring'), function ($query, $exp) {
                match ($exp) {
                    '7' => $query->whereBetween('expires_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()]),
                    '30' => $query->whereBetween('expires_at', [now()->startOfDay(), now()->addDays(30)->endOfDay()]),
                    '60' => $query->whereBetween('expires_at', [now()->startOfDay(), now()->addMonthsNoOverflow(2)->endOfDay()]),
                    '90' => $query->whereBetween('expires_at', [now()->startOfDay(), now()->addMonthsNoOverflow(3)->endOfDay()]),
                    'expired' => $query->whereNotNull('expires_at')->where('expires_at', '<', now()->startOfDay()),
                    default => null,
                };
            })
            // Renewal list (owner 2026-12-14): domains expiring between two dates, e.g. all of December, for Export CSV.
            ->when($this->day($request, 'from'), fn ($query, $from) => $query->where('expires_at', '>=', $from->startOfDay()))
            ->when($this->day($request, 'to'), fn ($query, $to) => $query->where('expires_at', '<=', $to->endOfDay()))
            ->tap(fn ($query) => \App\Support\AdminTable::dateRange($query, $request, 'registered_at', 'registered'))
            ->when($request->query('tld'), fn ($query, $tld) => $query->where('tld', strtolower(ltrim(trim((string) $tld), '.'))))
            ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('sync_error'))
            ->when($request->boolean('tasks'), fn ($query) => $query->where($work))
            ->when($request->boolean('epp'), fn ($query) => $query->whereNotNull('epp_requested_at'))
            ->when($request->query('ns'), function ($query, $ns) {
                $ns === 'unchecked' ? $query->whereNull('ns_status') : $query->where('ns_status', $ns);
            })
            ->when($request->boolean('whmcs_pending'), fn ($query) => $query->whereNotNull('legacy_whmcs_domain_id')->whereIn('status', ['pending', 'pending_transfer']))
            ->when($qLower !== '', function ($query) use ($qLower, $clientNo) {
                $query->where(function ($sub) use ($qLower, $clientNo) {
                    $sub->whereRaw('lower(name) like ?', ["%{$qLower}%"])
                        ->orWhereHas('user', function ($u) use ($qLower, $clientNo) {
                            $u->whereRaw('lower(email) like ?', ["%{$qLower}%"])
                                ->orWhereRaw('lower(name) like ?', ["%{$qLower}%"])
                                ->when($clientNo !== null, fn ($c) => $c->orWhere('client_number', $clientNo));
                        });
                });
            })
            // Owner 2026-12-21: live domains first (active, then pending ones), expired / cancelled at the end.
            ->orderByRaw("case when status = 'active' then 0 when status in ('pending', 'pending_transfer', 'grace', 'redemption') then 1 else 2 end")
            ->orderByRaw('case when pending_action is not null then 0 when epp_requested_at is not null then 1 when manual_task is not null then 2 else 3 end')
            ->orderBy('expires_at')
            ->orderBy('id');
    }

    private function setNameservers(DomainOperations $ops, Domain $domain, array $ns): array
    {
        [$ok, $message] = $ops->setNameservers($domain, $ns);
        if ($ok) {
            $domain->forceFill(['nameservers' => $ns, 'ns_checked_at' => null])->save();
            Audit::log('domain.nameservers_set_by_staff', $domain, ['nameservers' => $ns]);
            $ops->settleNameserverRequest($domain);
        }

        return [$ok, $message];
    }

    private function toggleLock(DomainOperations $ops, Domain $domain): array
    {
        $target = ! $domain->registrar_lock;
        [$ok, $message] = $ops->setLock($domain, $target);
        if ($ok) {
            $domain->forceFill(['registrar_lock' => $target])->save();
        }

        return [$ok, $message];
    }

    private function applyLock(DomainOperations $ops, Domain $domain, bool $locked): bool
    {
        [$ok] = $ops->setLock($domain, $locked);
        if ($ok) {
            $domain->forceFill(['registrar_lock' => $locked])->save();
        }

        return $ok;
    }

    private function csvSafe(mixed $value): string
    {
        $str = (string) ($value ?? '');

        return preg_match('/^[=+\-@]/', $str) ? "'".$str : $str;
    }
}
