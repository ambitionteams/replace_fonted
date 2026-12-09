<?php

namespace App\Services\Billing;

use App\Enums\BillingCycle;
use App\Events\InvoicePaid;
use App\Events\OrderPlaced;
use Carbon\CarbonInterface;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Cart\Promotions;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orders, invoices, payments, renewals and upgrades. Every amount comes from PricingService; nothing posted by
 * the browser is trusted. Paying an invoice is idempotent: gateways, callbacks and webhooks may all report the
 * same payment and only the first one changes anything.
 */
class BillingService
{
    public function __construct(private readonly PricingService $pricing, private readonly TaxCalculator $tax) {}

    /**
     * Currency an account is billed in: INR for Indian addresses; elsewhere USD, or another foreign currency
     * (EUR) when the client chose it in the switcher ($preferred). See TaxCalculator::currencyFor().
     */
    public function currencyFor(User $user, ?string $preferred = null): string
    {
        return $this->tax->currencyFor($user->country, $preferred);
    }

    /** A domain someone already holds or has on order with us (cancelled and expired ones can be ordered again). */
    public function liveDomainExists(string $name): bool
    {
        return Domain::where('name', $name)->whereNotIn('status', ['cancelled', 'expired'])->exists();
    }

    /**
     * Turns priced cart lines (Cart::lines($currency)) into an order with pending services and domains and one
     * unpaid invoice.
     *
     * @param  array<string,string>  $eppCodes  cart line id => EPP code, for transfers
     * @param  array<string,string>  $planDomains  cart line id => primary domain for a hosting plan
     */
    public function placeOrder(User $user, array $lines, string $currency, array $eppCodes = [], array $planDomains = [], ?PromoCode $promo = null): Invoice
    {
        return DB::transaction(function () use ($user, $lines, $currency, $eppCodes, $planDomains, $promo) {
            // The promo is re-checked under a row lock, so max_uses holds even when two orders land together.
            $discount = null;
            if ($promo) {
                $promo = PromoCode::lockForUpdate()->find($promo->id);
                $result = $promo ? app(Promotions::class)->evaluate($promo, $lines, $currency, $user) : ['error' => 'That code is not valid.'];
                if ($result['error']) {
                    throw ValidationException::withMessages(['cart' => [($promo?->code ?? 'Promo code').': '.$result['error']]]);
                }
                $discount = $result['discount'];
            }

            $order = Order::create([
                'user_id' => $user->id,
                'number' => 'O-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
                'currency' => $currency,
                'promo_code_id' => $promo?->id,
                'status' => 'pending',
                'total' => 0,
            ]);

            $items = [];
            foreach ($lines as $line) {
                if ($line['type'] === 'plan') {
                    $service = Service::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'plan_slug' => $line['slug'],
                        'group' => $line['group'],
                        'cycle' => $line['cycle'],
                        'domain' => $planDomains[$line['id']] ?? null,
                        'status' => 'pending',
                        'currency' => $currency,
                        'recurring_amount' => $line['renewal'],
                    ]);
                    $items[] = [
                        'kind' => 'new_service', 'service_id' => $service->id, 'amount' => $line['price'],
                        'description' => $line['title'].' ('.$line['detail'].')'.($service->domain ? ' for '.$service->domain : ''),
                        'meta' => ['cycle' => $line['cycle']],
                    ];
                    if ($line['setup'] > 0) {
                        $items[] = ['kind' => 'new_service', 'service_id' => $service->id, 'amount' => $line['setup'],
                            'description' => 'One-time setup: '.$line['title'], 'meta' => ['setup' => true]];
                    }
                } else {
                    $domain = Domain::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'name' => $line['domain'],
                        'tld' => $line['tld'],
                        'status' => 'pending',
                        'currency' => $currency,
                        'recurring_amount' => $line['renewal'],
                        'auto_renew' => true,
                        'nameservers' => array_values(config('billing.nameservers')),
                        'epp_code' => $line['action'] === 'transfer' ? ($eppCodes[$line['id']] ?? null) : null,
                    ]);
                    $items[] = [
                        'kind' => 'new_domain', 'domain_id' => $domain->id, 'amount' => $line['amount'],
                        'description' => ($line['action'] === 'transfer' ? 'Domain transfer: ' : 'Domain registration: ')
                            .$line['domain'].' ('.$line['years'].' '.Str::plural('year', $line['years']).')',
                        'meta' => ['action' => $line['action'], 'years' => $line['years']],
                    ];
                }
            }

            if ($promo && $discount > 0) {
                // A negative line before tax: GST is charged on the discounted amount. First invoice only.
                $items[] = [
                    'kind' => 'discount', 'amount' => -$discount,
                    'description' => "Promo code {$promo->code} ({$promo->label()})",
                    'meta' => ['promo_code_id' => $promo->id, 'code' => $promo->code],
                ];
                $promo->increment('used_count');
            }

            $invoice = $this->raise($user, $currency, $items, $order);
            $order->update(['total' => $invoice->total]);
            OrderPlaced::dispatch($order); // team alerts (Telegram + email), sent after the commit

            return $invoice;
        });
    }

    /** Unpaid renewal invoice for a service, reusing one that is already open. */
    public function renewService(Service $service): Invoice
    {
        if ($open = $service->openInvoice('renew_service')) {
            return $open;
        }
        // A scheduled downgrade takes effect with this renewal, at the smaller plan's price.
        $downgrade = $service->pending_plan_slug && $this->pricing->plan($service->pending_plan_slug) ? $service->pending_plan_slug : null;
        $slug = $downgrade ?? $service->plan_slug;
        $amount = $this->pricing->quote($slug, $service->cycle, $service->currency)['renewal']
            ?? (float) $service->recurring_amount;
        $months = BillingCycle::from($service->cycle)->months();
        $from = $service->next_due_at ?? now();
        $name = $downgrade
            ? $service->name().' moving to '.($this->pricing->plan($downgrade)['name'] ?? $downgrade)
            : $service->name();

        return $this->raise($service->user, $service->currency, [[
            'kind' => 'renew_service', 'service_id' => $service->id, 'amount' => $amount,
            'description' => 'Renewal: '.$name.($service->domain ? ' for '.$service->domain : '')
                .' ('.$from->format('j M Y').' to '.$from->copy()->addMonthsNoOverflow($months)->format('j M Y').')',
            'meta' => array_filter(['months' => $months, 'to_plan' => $downgrade]),
        ]], dueAt: $service->next_due_at);
    }

    /**
     * Smaller plans in the same group. A downgrade is not prorated: it is scheduled and applied at the next renewal.
     *
     * @return array<string, array{name: string, renewal: float}>
     */
    public function downgradeOptions(Service $service): array
    {
        if (! in_array($service->status, ['active', 'suspended'], true)) {
            return [];
        }
        $current = $this->pricing->quote($service->plan_slug, $service->cycle, $service->currency)['renewal']
            ?? (float) $service->recurring_amount;

        $options = [];
        foreach ($this->pricing->plans($service->group) as $plan) {
            $quote = $this->pricing->quote($plan['slug'], $service->cycle, $service->currency);
            if ($plan['slug'] !== $service->plan_slug && $quote && $quote['renewal'] < $current) {
                $options[$plan['slug']] = ['name' => $plan['name'], 'renewal' => (float) $quote['renewal']];
            }
        }

        return $options;
    }

    /** Schedules (or with null, cancels) a downgrade. An unpaid renewal at the old price is withdrawn so the next one is right. */
    public function scheduleDowngrade(Service $service, ?string $toSlug): bool
    {
        if ($toSlug !== null && ! isset($this->downgradeOptions($service)[$toSlug])) {
            return false;
        }
        $service->forceFill(['pending_plan_slug' => $toSlug])->save();
        $open = $service->openInvoice('renew_service');
        if ($open && $open->items()->count() === 1) {
            $open->update(['status' => 'cancelled']);
        }

        return true;
    }

    public function renewDomain(Domain $domain, int $years = 1): Invoice
    {
        if ($open = $domain->openInvoice()) {
            return $open;
        }
        $years = max(1, min(10, $years));
        $amount = ($this->pricing->tldPrice($domain->tld, 'renew', $domain->currency) ?? (float) $domain->recurring_amount) * $years;

        return $this->raise($domain->user, $domain->currency, [[
            'kind' => 'renew_domain', 'domain_id' => $domain->id, 'amount' => round($amount, 2),
            'description' => 'Domain renewal: '.$domain->name.' ('.$years.' '.Str::plural('year', $years).')',
            'meta' => ['years' => $years],
        ]], dueAt: $domain->expires_at);
    }

    /**
     * Plans this service can move up to, with the prorated charge for the rest of the current term:
     * (new renewal price - current renewal price) x share of the term left.
     *
     * @return array<string, array{name: string, charge: float, renewal: float}>
     */
    public function upgradeOptions(Service $service): array
    {
        if ($service->status !== 'active' || ! $service->next_due_at || $service->next_due_at->isPast()) {
            return [];
        }
        $current = $this->pricing->quote($service->plan_slug, $service->cycle, $service->currency)['renewal']
            ?? (float) $service->recurring_amount;
        $fraction = $this->remainingFraction($service);

        $options = [];
        foreach ($this->pricing->plans($service->group) as $plan) {
            $slug = $plan['slug'];
            $quote = $this->pricing->quote($slug, $service->cycle, $service->currency);
            if ($slug === $service->plan_slug || ! $quote || $quote['renewal'] <= $current) {
                continue;
            }
            $options[$slug] = [
                'name' => $plan['name'],
                'charge' => round(($quote['renewal'] - $current) * $fraction, 2),
                'renewal' => (float) $quote['renewal'],
            ];
        }

        return $options;
    }

    public function upgradeService(Service $service, string $toSlug): ?Invoice
    {
        $option = $this->upgradeOptions($service)[$toSlug] ?? null;
        if (! $option) {
            return null;
        }
        // One pending upgrade at a time: a new choice replaces the unpaid one.
        $service->openInvoice('upgrade_service')?->update(['status' => 'cancelled']);

        return $this->raise($service->user, $service->currency, [[
            'kind' => 'upgrade_service', 'service_id' => $service->id, 'amount' => $option['charge'],
            'description' => 'Upgrade: '.$service->name().' to '.$option['name'].', prorated to '.$service->next_due_at->format('j M Y'),
            'meta' => ['from_plan' => $service->plan_slug, 'to_plan' => $toSlug, 'new_recurring' => $option['renewal']],
        ]]);
    }

    /**
     * Records a captured payment and, the first time, numbers the tax invoice and activates what it paid for.
     * Safe to call repeatedly with the same gateway payment id.
     */
    public function markPaid(Invoice $invoice, string $gateway, string $paymentId, float $amount, string $currency, ?string $gatewayOrderId = null, array $payload = []): Invoice
    {
        $paid = DB::transaction(function () use ($invoice, $gateway, $paymentId, $amount, $currency, $gatewayOrderId, $payload) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if (Payment::where('gateway_payment_id', $paymentId)->exists()) {
                return null; // already processed (callback and webhook both arrived)
            }

            // Completes the attempt opened by PaymentGateway::begin() when there is one, else records a new payment.
            $record = function (string $status) use ($invoice, $gateway, $paymentId, $amount, $currency, $gatewayOrderId, $payload) {
                $attempt = $gatewayOrderId
                    ? Payment::where(['invoice_id' => $invoice->id, 'gateway' => $gateway, 'gateway_order_id' => $gatewayOrderId, 'status' => 'created'])->first()
                    : null;
                $attempt ??= new Payment(['invoice_id' => $invoice->id, 'gateway' => $gateway, 'gateway_order_id' => $gatewayOrderId]);
                $attempt->fill(['currency' => strtoupper($currency), 'amount' => $amount, 'status' => $status, 'gateway_payment_id' => $paymentId, 'payload' => $payload])->save();
            };

            if ($invoice->status === 'cancelled' || $invoice->isPaid()) {
                $record('refund_due');
                Log::warning('Payment received for a closed invoice; refund it.', ['invoice' => $invoice->id, 'payment' => $paymentId]);

                return null;
            }
            if (strtoupper($currency) !== $invoice->currency || abs($amount - (float) $invoice->total) > 0.01) {
                $record('failed');
                Log::error('Payment amount does not match the invoice.', ['invoice' => $invoice->id, 'amount' => $amount, 'currency' => $currency]);

                return null;
            }

            $record('captured');
            // A combined payment is not a supply: it never takes a tax invoice number. Its invoices get theirs below.
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'number' => $invoice->isMassPay() ? null : $this->nextInvoiceNumber()]);
            $invoice->order?->update(['status' => 'paid']);

            foreach ($invoice->items as $item) {
                $this->apply($item, $gateway, $paymentId);
            }
            if (! $invoice->isMassPay()) {
                $this->cancelMassPaysIncluding($invoice);
            }

            return $invoice;
        });

        if ($paid) {
            InvoicePaid::dispatch($paid);
        }

        return $invoice->fresh();
    }

    /** "AH/2026-27/00001": sequential per Indian financial year (April to March), max 16 characters as GST requires. */
    public function nextInvoiceNumber(?Carbon $at = null): string
    {
        $at ??= now();
        $start = $at->month >= 4 ? $at->year : $at->year - 1;
        $prefix = config('billing.invoice_prefix').'/'.$start.'-'.substr((string) ($start + 1), 2).'/';
        $last = Invoice::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * "Pay all": one combined payment for every unpaid invoice of the client in $currency (WHMCS calls it mass pay).
     * Returns the single invoice itself when there is only one, null when nothing is due. Any earlier open combined
     * payment is cancelled, so a client never holds two that overlap.
     */
    public function massPay(User $user, string $currency): ?Invoice
    {
        return DB::transaction(function () use ($user, $currency) {
            Invoice::where('user_id', $user->id)->where('type', 'mass_pay')->where('status', 'unpaid')->update(['status' => 'cancelled']);
            $due = Invoice::billable()->where('user_id', $user->id)->where('status', 'unpaid')->where('currency', $currency)->orderBy('id')->get();
            if ($due->count() < 2) {
                return $due->first();
            }

            $total = round((float) $due->sum('total'), 2);
            $mass = Invoice::create([
                'user_id' => $user->id, 'status' => 'unpaid', 'type' => 'mass_pay', 'currency' => $currency,
                'tax_type' => 'none', 'tax_rate' => 0, 'subtotal' => $total, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => $total,
                'place_of_supply' => $due->first()->place_of_supply, 'billing' => $user->billingSnapshot(), 'due_at' => today(),
            ]);
            foreach ($due as $invoice) {
                $mass->items()->create([
                    'kind' => 'invoice_payment', 'description' => 'Payment for '.$invoice->displayNumber(),
                    'amount' => $invoice->total, 'meta' => ['invoice_id' => $invoice->id],
                ]);
            }

            return $mass;
        });
    }

    /** An invoice paid on its own leaves any open combined payment that includes it out of date: cancel those. */
    private function cancelMassPaysIncluding(Invoice $invoice): void
    {
        Invoice::where('user_id', $invoice->user_id)->where('type', 'mass_pay')->where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('kind', 'invoice_payment')->where('meta->invoice_id', $invoice->id))
            ->update(['status' => 'cancelled']);
    }

    /** Raises an unpaid invoice with GST worked out from the customer's current billing address. */
    private function raise(User $user, string $currency, array $items, ?Order $order = null, ?CarbonInterface $dueAt = null): Invoice
    {
        $minimum = now()->addDays((int) config('billing.due_days'));
        $t = $this->tax->compute(array_sum(array_column($items, 'amount')), $this->tax->regimeFor($user));

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'order_id' => $order?->id,
            'status' => 'unpaid',
            'currency' => $currency,
            'tax_type' => $t['type'],
            'tax_rate' => $t['rate'],
            'subtotal' => $t['subtotal'],
            'cgst' => $t['cgst'],
            'sgst' => $t['sgst'],
            'igst' => $t['igst'],
            'total' => $t['total'],
            'place_of_supply' => $t['place_of_supply'],
            'billing' => $user->billingSnapshot(),
            // Renewals fall due on the renewal date itself (never sooner than the usual payment window).
            'due_at' => $dueAt && $dueAt->greaterThan($minimum) ? $dueAt : $minimum,
        ]);

        foreach ($items as $item) {
            $invoice->items()->create($item + ['sac' => config('billing.sac'), 'amount' => round($item['amount'], 2)]);
        }

        return $invoice;
    }

    private function apply(InvoiceItem $item, string $gateway = '', string $paymentId = ''): void
    {
        $meta = $item->meta ?? [];

        match ($item->kind) {
            // One line of a combined payment: pays that invoice in full (numbers it, applies its items).
            'invoice_payment' => ($inv = Invoice::find($meta['invoice_id'] ?? 0)) && $inv->status === 'unpaid' && $this->markPaid(
                $inv, 'mass_pay', "{$paymentId}#{$inv->id}", (float) $inv->total, $inv->currency, null, ['mass_pay_invoice_id' => $item->invoice_id],
            ),
            'new_service' => ($s = Service::find($item->service_id)) && $s->status === 'pending' && $s->update([
                'status' => 'active',
                'activated_at' => now(),
                'next_due_at' => now()->addMonthsNoOverflow(BillingCycle::from($s->cycle)->months()),
            ]),
            // Buying a domain is manual: it stays pending until staff place it at the registrar and press "Mark active".
            'new_domain' => ($d = Domain::find($item->domain_id)) && $d->status === 'pending' && $d->update([
                'pending_action' => ($meta['action'] ?? 'register') === 'transfer' ? 'transfer' : 'register',
                'pending_years' => max(1, (int) ($meta['years'] ?? 1)),
                'pending_since' => now(),
            ]),
            // Suspended services are unsuspended by the InvoicePaid listener (control panel first, then status).
            'renew_service' => ($s = Service::find($item->service_id)) && $s->forceFill([
                'next_due_at' => ($s->next_due_at ?? now())->copy()->addMonthsNoOverflow((int) ($meta['months'] ?? 1)),
            ] + (isset($meta['to_plan']) ? [
                'plan_slug' => $meta['to_plan'],
                'pending_plan_slug' => null,
                'recurring_amount' => $item->amount,
            ] : []))->save(),
            // Renewals are manual too: staff renew at the registrar, then "Mark renewed" extends expires_at by these years.
            'renew_domain' => ($d = Domain::find($item->domain_id)) && $d->update([
                'pending_action' => 'renew',
                'pending_years' => ($d->pending_action === 'renew' ? (int) $d->pending_years : 0) + max(1, (int) ($meta['years'] ?? 1)),
                'pending_since' => $d->pending_since ?? now(),
            ]),
            'upgrade_service' => ($s = Service::find($item->service_id)) && $s->update([
                'plan_slug' => $meta['to_plan'],
                'pending_plan_slug' => null,
                'recurring_amount' => $meta['new_recurring'],
            ]),
            default => null,
        };
    }

    private function remainingFraction(Service $service): float
    {
        $end = $service->next_due_at;
        $start = $end->copy()->subMonthsNoOverflow(BillingCycle::from($service->cycle)->months());
        $term = $start->diffInSeconds($end);

        return $term > 0 ? max(0.0, min(1.0, now()->diffInSeconds($end) / $term)) : 0.0;
    }
}
