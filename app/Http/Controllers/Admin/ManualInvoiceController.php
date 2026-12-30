<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\InvoiceMail;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\TaxCalculator;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Staff create an invoice for a client and email it (owner 2026-12-28): renewals of the client's items and free lines. */
class ManualInvoiceController extends Controller
{
    private const ROWS = 5;

    /** Items listed per type; the search box finds the others. */
    private const LIST = 25;

    public function __construct(private readonly BillingService $billing) {}

    /** A normal invoice that is open or paid; not wallet top-ups, combined payments or cancelled ones. */
    public static function canEmail(Invoice $invoice): bool
    {
        return $invoice->type === 'tax' && in_array($invoice->status, ['unpaid', 'paid'], true) && filled($invoice->user?->email);
    }

    public function create(Request $request, PricingService $pricing): View
    {
        $find = trim((string) $request->query('find'));
        $client = $request->filled('client') ? User::where('role', 'client')->find((int) $request->query('client')) : null;
        $q = trim((string) $request->query('item'));
        $pick = preg_match('/^(service|domain):(\d+)$/', (string) $request->query('pick'), $m) ? [$m[1], (int) $m[2]] : [null, 0];
        $items = $client ? $this->items($client, $q, $pick) : collect();
        $picked = $items->firstWhere('key', $pick[0].':'.$pick[1]);

        return view('admin.invoices.create', [
            'find' => $find,
            'matches' => $find === '' ? collect() : User::where('role', 'client')->search($find)->orderBy('name')->limit(20)->get(),
            'client' => $client,
            'q' => $q,
            'items' => $items,
            'picked' => $picked['key'] ?? null,
            'rows' => self::ROWS,
            'currency' => $picked['currency'] ?? ($client ? $this->billing->currencyFor($client) : null),
            'currencies' => array_keys($pricing->currencies()),
            'whmcsOpen' => ! WhmcsSync::closed(),
            'due' => today()->addDays((int) config('billing.due_days'))->toDateString(),
        ]);
    }

    public function store(Request $request, PricingService $pricing, TaxCalculator $tax): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'client')],
            'currency' => ['required', Rule::in(array_keys($pricing->currencies()))],
            'due_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'services' => ['nullable', 'array', 'max:50'],
            'services.*' => ['integer', 'distinct'],
            'domains' => ['nullable', 'array', 'max:50'],
            'domains.*' => ['integer', 'distinct'],
            'years' => ['nullable', 'array'],
            'years.*' => ['nullable', 'integer', 'min:1', 'max:10'],
            'lines' => ['nullable', 'array', 'max:'.self::ROWS],
            'lines.*.description' => ['nullable', 'string', 'max:255', 'required_with:lines.*.amount'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99', 'required_with:lines.*.description'],
            'send' => ['nullable', 'boolean'],
        ], [
            'due_at.after_or_equal' => 'The due date cannot be in the past.',
            'lines.*.description.required_with' => 'Write what this amount is for.',
            'lines.*.amount.required_with' => 'Enter the amount for this line.',
        ]);
        $client = User::findOrFail($data['user_id']);
        if ($client->isClosed()) {
            throw ValidationException::withMessages(['user_id' => 'This client account is closed.']);
        }

        // Only this client's own records: a foreign id is refused, never invoiced.
        $services = $client->services()->whereIn('id', $data['services'] ?? [])->get();
        $domains = $client->domains()->whereIn('id', $data['domains'] ?? [])->get();
        if ($services->count() !== count($data['services'] ?? []) || $domains->count() !== count($data['domains'] ?? [])) {
            throw ValidationException::withMessages(['renew' => 'One of the ticked items does not belong to this client.']);
        }
        foreach ($services as $service) {
            if (! in_array($service->status, ['active', 'suspended'], true) || ! $service->isRecurring()) {
                throw ValidationException::withMessages(['renew' => $service->name().' cannot be renewed: only active or suspended services can.']);
            }
        }
        $withYears = $domains->map(function (Domain $domain) use ($data) {
            $years = (int) ($data['years'][$domain->id] ?? 1);
            $renewal = $domain->renewal();
            if (! $renewal['open'] || $years > $renewal['max_years']) {
                throw ValidationException::withMessages(['renew' => $domain->name.': '.($renewal['reason'] ?? 'at most '.$renewal['max_years'].' years can be added now.')]);
            }

            return [$domain, $years];
        });
        $lines = collect($data['lines'] ?? [])->filter(fn ($l) => filled($l['description'] ?? null) && filled($l['amount'] ?? null))
            ->map(fn ($l) => ['description' => trim($l['description']), 'amount' => round((float) $l['amount'], 2)])->values()->all();
        if ($services->isEmpty() && $domains->isEmpty()) {
            if ($lines === []) {
                throw ValidationException::withMessages(['renew' => 'Tick something to renew, or write at least one line with an amount.']);
            }
            if ($tax->currencyFor($client->country, $data['currency']) !== $data['currency']) {
                throw ValidationException::withMessages(['currency' => 'Clients outside India are billed in '.implode(' or ', $tax->foreignCurrencies()).'.']);
            }
        }

        $invoice = $this->billing->staffInvoice($client, $data['currency'], $services, $withYears, $lines, Carbon::parse($data['due_at']), $data['notes'] ?? null);
        Audit::log('invoice.created_by_staff', $invoice, ['client' => $client->id, 'total' => (float) $invoice->total, 'currency' => $invoice->currency]);

        $to = redirect()->route('admin.invoices.show', $invoice);
        if (! $request->boolean('send')) {
            return $to->with('status', 'Invoice created. Press Email to client to send it.');
        }

        return $this->send($invoice)
            ? $to->with('status', 'Invoice created and emailed to '.$client->email.'.')
            : $to->with('error', 'The invoice is created, but the email could not be sent. Check Settings > Outgoing email, then press Email to client.');
    }

    public function email(Invoice $invoice): RedirectResponse
    {
        abort_unless(self::canEmail($invoice), 404);

        return $this->send($invoice)
            ? back()->with('status', 'Invoice emailed to '.$invoice->user->email.'.')
            : back()->with('error', 'The email could not be sent. Check Settings > Outgoing email and try again.');
    }

    private function send(Invoice $invoice): bool
    {
        try {
            Mail::to($invoice->user->email)->send(new InvoiceMail($invoice->fresh(['items', 'user']), auth()->id()));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        Audit::log('invoice.emailed', $invoice, ['to' => $invoice->user->email]);

        return true;
    }

    /** The client's renewable services and domains, soonest first, the picked one always among them. */
    private function items(User $client, string $q, array $pick): Collection
    {
        $like = '%'.addcslashes($q, '%_\\').'%';
        $order = fn ($query, string $type, string $column) => $query
            ->when($pick[0] === $type, fn ($w) => $w->orderByRaw('case when id = ? then 0 else 1 end', [$pick[1]]))->orderBy($column)->limit(self::LIST)->get();
        $services = $order($client->services()->whereIn('status', ['active', 'suspended'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('domain', 'like', $like)->orWhere('plan_slug', 'like', $like))), 'service', 'next_due_at');
        $domains = $order($client->domains()->whereIn('status', ['active', 'expired'])->when($q !== '', fn ($w) => $w->where('name', 'like', $like)), 'domain', 'expires_at');

        return $services->filter->isRecurring()->map(fn (Service $s) => [
            'key' => 'service:'.$s->id, 'type' => 'service', 'id' => $s->id, 'name' => $s->name(), 'detail' => $s->domain, 'date' => $s->next_due_at,
            'price' => $s->recurring_amount, 'per' => $s->cycleLabel(), 'currency' => $s->currency, 'open' => $s->openInvoice('renew_service'),
            'closed' => null, 'max_years' => 0, 'whmcs' => (bool) $s->legacy_whmcs_service_id,
        ])->concat($domains->map(function (Domain $d) {
            $renewal = $d->renewal();

            return [
                'key' => 'domain:'.$d->id, 'type' => 'domain', 'id' => $d->id, 'name' => $d->name, 'detail' => 'Domain', 'date' => $d->expires_at,
                'price' => $d->recurring_amount, 'per' => '1 year', 'currency' => $d->currency, 'open' => $d->openInvoice(),
                'closed' => $renewal['open'] ? null : $renewal['reason'], 'max_years' => $renewal['max_years'], 'whmcs' => (bool) $d->legacy_whmcs_domain_id,
            ];
        }))->values();
    }
}
