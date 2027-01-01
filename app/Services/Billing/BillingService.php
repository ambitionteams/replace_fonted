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
use App\Services\Domains\DomainOrderRule;
use App\Services\Notify\Telegram;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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
     * Currency an account is billed in: INR for Indian addresses (or the currency they chose); elsewhere USD, or another foreign currency
     * (EUR) when the client chose it in the switcher ($preferred). See TaxCalculator::currencyFor().
     */
    public function currencyFor(User $user, ?string $preferred = null): string
    {
        return $this->tax->currencyFor($user->country, $preferred);
    }

    /**
     * A domain someone already holds or has on order with us (Domain::scopeHeld()).
     */
    public function liveDomainExists(string $name): bool
    {
        return Domain::held($name)->exists();
    }

    /**
     * Turns priced cart lines (Cart::lines($currency)) into an order with pending services and domains and one
     * unpaid invoice.
     *
     * @param  array<string,string>  $eppCodes  cart line id => EPP code, for transfers
     * @param  array<string,string>  $planDomains  cart line id => primary domain for a hosting plan
     * @param  array{ip?: ?string, placed_by?: ?int}  $options  where the order came from; placed_by = the staff member who
     *                                                          placed it for the client (Admin\OrderController, App\Services\Orders\StaffOrders)
     *
     * Lines may also be type "renew" (staff orders only: renew an existing domain, ['domain_id', 'domain', 'years', 'amount']).
     * Each new service / domain records first_payment_amount (its line after promo, before tax) next to recurring_amount (renewal price).
     */
    public function placeOrder(User $user, array $lines, string $currency, array $eppCodes = [], array $planDomains = [], ?PromoCode $promo = null, array $options = []): Invoice
    {
        $lines = array_values($lines);

        // One order at a time per domain name, taken before the transaction so that it sees what the order before it saved.
        $names = array_unique(array_column(array_filter($lines, fn ($l) => $l['type'] === 'domain'), 'domain'));
        sort($names);
        $locks = [];
        try {
            foreach ($names as $name) {
                ($lock = Cache::lock('order-domain:'.$name, 60))->block(15);
                $locks[] = $lock;
            }

            return $this->createOrder($user, $lines, $currency, $eppCodes, $planDomains, $promo, $options);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['cart' => ['Someone else is ordering this domain right now. Try again in a minute.']]);
        } finally {
            foreach ($locks as $lock) {
                $lock->release();
            }
        }
    }

    private function createOrder(User $user, array $lines, string $currency, array $eppCodes, array $planDomains, ?PromoCode $promo, array $options): Invoice
    {
        $invoice = DB::transaction(function () use ($user, $lines, $currency, $eppCodes, $planDomains, $promo, $options) {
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
                'number' => \App\Support\OrderNumber::take(),
                'currency' => $currency,
                'promo_code_id' => $promo?->id,
                'status' => 'pending',
                'total' => 0,
                'ip_address' => $options['ip'] ?? null,
                'placed_by_id' => $options['placed_by'] ?? null,
                // Fraud check (App\Services\Orders\FraudCheck), worked out by the checkout before this call.
                'risk_score' => isset($options['risk']) ? (int) $options['risk']['score'] : null,
                'risk_reasons' => isset($options['risk']) ? ($options['risk']['reasons'] ?: []) : null,
                'ip_country' => $options['risk']['ip_country'] ?? null,
            ]);
            $shares = $this->discountShares($lines, $promo, (float) ($discount ?? 0));

            $items = [];
            $serviceOf = []; // plan line id => its service, to note which plan a free domain belongs to (FreeDomains)
            foreach ($lines as $i => $line) {
                $first = round($line['amount'] - ($shares[$i] ?? 0), 2);
                if ($line['type'] === 'renew') {
                    $items[] = [
                        'kind' => 'renew_domain', 'domain_id' => $line['domain_id'], 'amount' => $line['amount'],
                        'description' => "Domain Renewal - {$line['domain']} - {$line['years']} Year/s",
                        'meta' => ['years' => $line['years']] + $this->renewalPeriod(Domain::find($line['domain_id']), (int) $line['years']),
                    ];
                } elseif ($line['type'] === 'plan') {
                    $service = Service::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'plan_slug' => $line['slug'],
                        'group' => $line['group'],
                        'cycle' => $line['cycle'],
                        'domain' => $planDomains[$line['id']] ?? null,
                        'quantity' => (int) ($line['qty'] ?? 1),
                        'provider_data' => isset($options['email_setup'][$line['id']]) ? ['setup' => $options['email_setup'][$line['id']]] : null,
                        'status' => 'pending',
                        'currency' => $currency,
                        'recurring_amount' => $line['renewal'],
                        'first_payment_amount' => $first,
                    ]);
                    $serviceOf[$line['id']] = $service->id;
                    $items[] = [
                        'kind' => 'new_service', 'service_id' => $service->id, 'amount' => $line['price'],
                        // Worded like WHMCS; the period is printed behind it (InvoiceItem::period()).
                        'description' => $line['title'].(! empty($line['seats']) ? ' - '.Str::after($line['detail'], ', ') : '').($service->domain ? ' - '.$service->domain : ''),
                        'meta' => ['cycle' => $line['cycle']],
                    ];
                    if ($line['setup'] > 0) {
                        $items[] = ['kind' => 'new_service', 'service_id' => $service->id, 'amount' => $line['setup'],
                            'description' => 'One-time setup: '.$line['title'], 'meta' => ['setup' => true]];
                    }
                } else {
                    if ($held = Domain::held($line['domain'])->first()) { // the last word: also a name ordered a second ago or twice in this order
                        throw ValidationException::withMessages(['cart' => [DomainOrderRule::heldMessage($held, isset($options['placed_by']) ? null : $user)]]);
                    }
                    $domain = Domain::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'name' => $line['domain'],
                        'tld' => $line['tld'],
                        'status' => 'pending',
                        'currency' => $currency,
                        'recurring_amount' => $line['renewal'],
                        'first_payment_amount' => $first,
                        'auto_renew' => true,
                        'nameservers' => array_values(config('billing.nameservers')),
                        'epp_code' => $line['action'] === 'transfer' ? ($eppCodes[$line['id']] ?? null) : null,
                    ]);
                    $items[] = [
                        'kind' => 'new_domain', 'domain_id' => $domain->id, 'amount' => $line['amount'],
                        'description' => 'Domain '.($line['action'] === 'transfer' ? 'Transfer' : 'Registration')." - {$line['domain']} - {$line['years']} Year/s",
                        'meta' => ['action' => $line['action'], 'years' => $line['years']]
                            + (isset($line['free_with']) ? ['free_line' => $line['free_with']] : [])
                            + (isset($line['free_service']) ? ['free_service' => $line['free_service']] : []),
                    ];
                }
            }
            foreach ($items as $k => $item) { // the plan may come after its domain in the cart
                if (isset($item['meta']['free_line'])) {
                    $items[$k]['meta']['free_service'] = $serviceOf[$item['meta']['free_line']] ?? throw new \LogicException('A free domain without its plan.');
                    unset($items[$k]['meta']['free_line']);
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

        // A 100% promo code: no gateway takes a payment of 0, so the order counts as paid at once.
        return (float) $invoice->total <= 0 ? $this->markPaid($invoice, 'promo', 'PROMO-'.$invoice->id, 0.0, $invoice->currency) : $invoice;
    }

    /** Unpaid renewal invoice for a service, reusing one that is already open. */
    public function renewService(Service $service): Invoice
    {
        return $this->oneAtATime($service->user_id, fn () => $service->openInvoice('renew_service')
            ?? $this->raise($service->user, $service->currency, [$this->serviceRenewalLine($service)], dueAt: $service->next_due_at));
    }

    /** Two clicks on Renew at once never make two invoices: the second waits, then finds the first one's. */
    private function oneAtATime(int $userId, \Closure $make): Invoice
    {
        return DB::transaction(function () use ($userId, $make) {
            User::whereKey($userId)->lockForUpdate()->first();

            return $make();
        });
    }

    /** The list renewal price of a plan for this service: email products are priced per mailbox. */
    private function listRenewal(Service $service, string $slug): ?float
    {
        $price = $this->pricing->quote($slug, $service->cycle, $service->currency)['renewal'] ?? null;
        $seats = in_array($service->group, Service::SEAT_GROUPS, true) ? max(1, (int) $service->quantity) : 1;

        return $price === null ? null : round((float) $price * $seats, 2);
    }

    /** A server stays where it is: only plans of the same location can take it over. */
    private function sameLocation(Service $service, array $plan): bool
    {
        $where = fn (?array $p) => strtolower(trim((string) ($p['resources']['location'] ?? $p['specs']['location'] ?? '')));
        $current = $service->isServer() ? $where($this->pricing->plan($service->plan_slug)) : '';

        return $current === '' || $where($plan) === $current;
    }

    /** Invoice line that renews a service for one more term. */
    private function serviceRenewalLine(Service $service): array
    {
        // An unpaid upgrade was prorated to the term that is ending: it can no longer be paid (owner 2026-12-22).
        $service->openInvoice('upgrade_service')?->update(['status' => 'cancelled']);
        // A scheduled downgrade takes effect with this renewal, at the smaller plan's price.
        $downgrade = $service->pending_plan_slug && $this->pricing->plan($service->pending_plan_slug) ? $service->pending_plan_slug : null;
        $slug = $downgrade ?? $service->plan_slug;
        // WHMCS rule: a renewal bills the service's own recurring amount (set at order time, kept from WHMCS on import,
        // or edited by staff), so existing clients keep their price. A downgrade moves to the smaller plan's catalogue price.
        $amount = ! $downgrade && (float) $service->recurring_amount > 0
            ? (float) $service->recurring_amount
            : ($this->listRenewal($service, $slug) ?? (float) $service->recurring_amount);
        $months = BillingCycle::from($service->cycle)->months();
        $from = $service->next_due_at ?? now();
        $name = $downgrade
            ? $service->name().' moving to '.($this->pricing->plan($downgrade)['name'] ?? $downgrade)
            : $service->name();

        return [
            'kind' => 'renew_service', 'service_id' => $service->id, 'amount' => $amount,
            'description' => $name.($service->domain ? ' - '.$service->domain : ''),
            'meta' => array_filter(['months' => $months, 'to_plan' => $downgrade]) + $this->period($from, $from->copy()->addMonthsNoOverflow($months)),
        ];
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
        $current = $this->listRenewal($service, $service->plan_slug) ?? (float) $service->recurring_amount;

        $options = [];
        foreach ($this->pricing->plans($service->group) as $plan) {
            $price = $this->listRenewal($service, $plan['slug']);
            if ($plan['slug'] !== $service->plan_slug && $price !== null && $price < $current && $this->sameLocation($service, $plan)) {
                $options[$plan['slug']] = ['name' => $plan['name'], 'renewal' => $price];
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
        return $this->oneAtATime($domain->user_id, fn () => $this->renewDomainNow($domain, max(1, min((int) config('registrars.max_years', 10), $years))));
    }

    private function renewDomainNow(Domain $domain, int $years): Invoice
    {
        if ($open = $domain->openInvoice()) {
            // The client picked another number of years: replace the unpaid renewal invoice (only a plain one: one
            // line, nothing paid on it). Anything else is kept and shown as it is.
            $line = $open->items()->first();
            if ((int) ($line?->meta['years'] ?? 1) === $years || $open->items()->count() > 1 || $open->payments()->exists()) {
                return $open;
            }
            $open->update(['status' => 'cancelled']);
            Audit::log('invoice.renewal_replaced', $open, ['domain' => $domain->name, 'years' => $years]);
        }

        return $this->raise($domain->user, $domain->currency, [$this->domainRenewalLine($domain, $years)], dueAt: $domain->expires_at);
    }

    /** Invoice line that renews a domain for $years. */
    private function domainRenewalLine(Domain $domain, int $years): array
    {
        // WHMCS rule: the domain's own recurring amount (per year) wins; the TLD price is the fallback.
        $perYear = (float) $domain->recurring_amount > 0
            ? (float) $domain->recurring_amount
            : ($this->pricing->tldPrice($domain->tld, 'renew', $domain->currency) ?? 0.0);
        $amount = $perYear * $years;

        return [
            'kind' => 'renew_domain', 'domain_id' => $domain->id, 'amount' => round($amount, 2),
            'description' => "Domain Renewal - {$domain->name} - {$years} Year/s",
            'meta' => ['years' => $years] + $this->renewalPeriod($domain, $years),
        ];
    }

    /** @return array{from?: string, until?: string} the years a renewal adds, empty when the expiry date is unknown */
    private function renewalPeriod(?Domain $domain, int $years): array
    {
        return $domain?->expires_at ? $this->period($domain->expires_at, $domain->expiryAfterRenewal($years)) : [];
    }

    /** @return array{from: string, until: string} first and last day (the day before the next due date) of a term, printed on the line */
    private function period(CarbonInterface $from, CarbonInterface $end): array
    {
        $day = fn (CarbonInterface $d) => $d->copy()->timezone('Asia/Kolkata');

        $first = $day($from)->toDateString();

        return ['from' => $first, 'until' => max($first, $day($end)->subDay()->toDateString())];
    }

    /**
     * An invoice staff make by hand for a client (owner 2026-12-28): renewals of the client's own services and domains
     * (priced here, extended when it is paid) and free lines with an amount before tax. Tax as on every invoice.
     *
     * @param  iterable<Service>  $services
     * @param  iterable<array{0: Domain, 1: int}>  $domains  domain and years
     * @param  list<array{description: string, amount: float}>  $lines
     */
    public function staffInvoice(User $user, string $currency, iterable $services, iterable $domains, array $lines, CarbonInterface $dueAt, ?string $notes = null): Invoice
    {
        return DB::transaction(function () use ($user, $currency, $services, $domains, $lines, $dueAt, $notes) {
            User::whereKey($user->id)->lockForUpdate()->first(); // two clicks at once never invoice a renewal twice
            $items = [];
            foreach ($services as $service) {
                $this->refuseOpen($service->name(), $service->openInvoice('renew_service'), $service->currency, $currency);
                $items[] = $this->serviceRenewalLine($service);
            }
            foreach ($domains as [$domain, $years]) {
                $this->refuseOpen($domain->name, $domain->openInvoice(), $domain->currency, $currency);
                $items[] = $this->domainRenewalLine($domain, $years);
            }
            foreach ($lines as $line) {
                $items[] = ['kind' => 'custom', 'description' => $line['description'], 'amount' => (float) $line['amount']];
            }

            $invoice = $this->raise($user, $currency, $items, dueAt: $dueAt);
            if (filled($notes)) {
                $invoice->update(['notes' => trim($notes)]);
            }

            return $invoice;
        });
    }

    private function refuseOpen(string $name, ?Invoice $open, string $itemCurrency, string $currency): void
    {
        if ($open) {
            throw \Illuminate\Validation\ValidationException::withMessages(['renew' => "{$name} already has an unpaid renewal invoice ({$open->displayNumber()}). Send that one, or cancel it first."]);
        }
        if ($itemCurrency !== $currency) {
            throw \Illuminate\Validation\ValidationException::withMessages(['currency' => "{$name} is billed in {$itemCurrency}. Choose {$itemCurrency}, or make a separate invoice for it."]);
        }
    }

    /**
     * Plans this service can move up to, with the prorated charge for the rest of the current term:
     * (new renewal price - current renewal price) x share of the term left.
     *
     * @return array<string, array{name: string, charge: float, renewal: float}>
     */
    public function upgradeOptions(Service $service): array
    {
        if (in_array($service->group, Service::HAND_BUILT_GROUPS, true)) {
            return []; // a bigger size is ordered from the sales team, like the server itself (owner 2027-01-01)
        }
        if ($service->status !== 'active' || ! $service->next_due_at || $service->next_due_at->isPast()) {
            return [];
        }
        $current = $this->listRenewal($service, $service->plan_slug) ?? (float) $service->recurring_amount;
        $fraction = $this->remainingFraction($service);

        $options = [];
        foreach ($this->pricing->plans($service->group) as $plan) {
            $slug = $plan['slug'];
            $price = $this->listRenewal($service, $slug);
            if ($slug === $service->plan_slug || $price === null || $price <= $current || ! $this->sameLocation($service, $plan)) {
                continue;
            }
            $options[$slug] = [
                'name' => $plan['name'],
                'charge' => round(($price - $current) * $fraction, 2),
                'renewal' => $price,
            ];
        }

        return $options;
    }

    public function upgradeService(Service $service, string $toSlug): ?Invoice
    {
        $option = $this->upgradeOptions($service)[$toSlug] ?? null;
        if (! $option || ! $service->next_due_at || $service->next_due_at->isPast() || $service->openInvoice('renew_service')) {
            return null; // pay the renewal first: an upgrade is prorated only inside the current term
        }
        // One pending upgrade at a time: a new choice replaces the unpaid one.
        $service->openInvoice('upgrade_service')?->update(['status' => 'cancelled']);

        return $this->raise($service->user, $service->currency, [[
            'kind' => 'upgrade_service', 'service_id' => $service->id, 'amount' => $option['charge'],
            'description' => 'Upgrade - '.$service->name().' to '.$option['name'].($service->domain ? ' - '.$service->domain : ''),
            'meta' => $this->period(now(), $service->next_due_at) + ['from_plan' => $service->plan_slug, 'to_plan' => $toSlug, 'new_recurring' => $option['renewal'],
                'term_end' => $service->next_due_at->toIso8601String()],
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

            $closed = $invoice->status === 'cancelled' || $invoice->isPaid();
            // Also money of another amount (the invoice changed while the client paid): it really arrived, so staff must see it.
            if ($closed || strtoupper($currency) !== $invoice->currency || abs($amount - $invoice->balance()) > 0.01) {
                $record('refund_due');
                Log::warning('Payment received that does not pay this invoice; refund it.', ['invoice' => $invoice->id, 'payment' => $paymentId]);
                Audit::log('payment.refund_due', $invoice, ['transaction' => $paymentId, 'gateway' => $gateway, 'amount' => $amount, 'currency' => strtoupper($currency), 'invoice_status' => $invoice->status]);
                $text = "<b>Payment to refund</b>\n".Telegram::e($invoice->displayNumber()).($closed ? ' was already '.$invoice->status : ' has '.$invoice->currency.' '.number_format($invoice->balance(), 2).' left to pay').' when '.strtoupper($currency).' '.number_format($amount, 2)
                    ." arrived.\nClient: ".Telegram::e((string) $invoice->user?->email)."\nTransaction ID: ".Telegram::e($paymentId);
                DB::afterCommit(static function () use ($text) {
                    self::tellTeam($text);
                });

                return null;
            }

            $record('captured');
            $this->refreshGstin($invoice);
            // A combined payment is not a supply: it never takes a tax invoice number. Its invoices get theirs below.
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'number' => $invoice->isMassPay() ? null : \App\Support\InvoiceNumber::take()]);
            if ($invoice->order?->status === 'pending') { // an order staff already accepted stays "active"
                $invoice->order->update(['status' => 'paid']);
            }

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
            Order::settle($paid->order_id); // everything in it may be built already
        }

        return $invoice->fresh();
    }

    /**
     * A client who adds (or removes) the GSTIN between the invoice and its payment gets the right kind of invoice
     * (owner 2026-12-30: the billing address decides). Never changes the amount; WHMCS invoices keep their details.
     */
    private function refreshGstin(Invoice $invoice): void
    {
        $user = $invoice->user;
        if (! $user || $invoice->type !== 'tax' || $invoice->legacy_whmcs_invoice_id || ($invoice->billing['gstin'] ?? null) == $user->gstin
            || strtoupper((string) $user->country) !== 'IN' || ($invoice->billing['country'] ?? 'IN') !== 'IN') {
            return;
        }
        $change = ['billing' => $user->billingSnapshot()];
        if (! $invoice->withoutTax()) {
            $t = $this->tax->compute((float) $invoice->subtotal, $this->tax->regimeFor($user));
            if (abs($t['total'] - (float) $invoice->total) > 0.001) {
                return; // a rounding difference of the split: the paid amount wins
            }
            $change += ['tax_type' => $t['type'], 'cgst' => $t['cgst'], 'sgst' => $t['sgst'], 'igst' => $t['igst'], 'place_of_supply' => $t['place_of_supply']];
        }
        $invoice->update($change);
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

            $total = round((float) $due->sum(fn (Invoice $i) => $i->balance()), 2);
            $mass = Invoice::create([
                'user_id' => $user->id, 'status' => 'unpaid', 'type' => 'mass_pay', 'currency' => $currency,
                'tax_type' => 'none', 'tax_rate' => 0, 'subtotal' => $total, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => $total,
                'place_of_supply' => $due->first()->place_of_supply, 'billing' => $user->billingSnapshot(), 'due_at' => today(),
            ]);
            foreach ($due as $invoice) {
                $mass->items()->create([
                    'kind' => 'invoice_payment', 'description' => 'Payment for '.$invoice->displayNumber(),
                    'amount' => $invoice->balance(), 'meta' => ['invoice_id' => $invoice->id],
                ]);
            }

            return $mass;
        });
    }

    /**
     * Splits a promo discount over the lines it applies to (same rule as Promotions::evaluate), in proportion to their
     * amounts; the last line takes the rounding. Line index => share.
     *
     * @return array<int, float>
     */
    private function discountShares(array $lines, ?PromoCode $promo, float $discount): array
    {
        if (! $promo || $discount <= 0) {
            return [];
        }
        $groups = $promo->applies_to ?: null;
        $eligible = array_filter($lines, fn ($l) => $l['amount'] > 0 && ($groups === null
            || in_array($l['type'] === 'plan' ? $l['group'] : Promotions::DOMAINS, $groups, true)));
        $base = array_sum(array_column($eligible, 'amount'));
        if ($base <= 0) {
            return [];
        }
        $shares = [];
        $left = $discount;
        $last = array_key_last($eligible);
        foreach ($eligible as $i => $line) {
            $shares[$i] = $i === $last ? round($left, 2) : round($discount * $line['amount'] / $base, 2);
            $left -= $shares[$i];
        }

        return $shares;
    }

    /** An invoice paid on its own leaves any open combined payment that includes it out of date: cancel those. */
    public function cancelMassPaysIncluding(Invoice $invoice): void
    {
        Invoice::where('user_id', $invoice->user_id)->where('type', 'mass_pay')->where('status', 'unpaid')
            ->whereHas('items', fn ($q) => $q->where('kind', 'invoice_payment')->where('meta->invoice_id', $invoice->id))
            ->update(['status' => 'cancelled']);
    }

    /** Raises an unpaid invoice with GST worked out from the customer's current billing address. */
    private function raise(User $user, string $currency, array $items, ?Order $order = null, ?CarbonInterface $dueAt = null): Invoice
    {
        // A renewal falls due on the renewal date itself (owner's rule: suspended that day if unpaid), or today when that
        // date has already passed. Everything else (new orders, upgrades) gets the usual payment window.
        $due = $dueAt ? Carbon::parse($dueAt)->startOfDay()->max(today()) : today()->addDays((int) config('billing.due_days'));
        $t =$this->tax->compute(array_sum(array_column($items, 'amount')), $this->tax->regimeFor($user));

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
            'due_at' => $due,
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
            // One line of a combined payment: pays that invoice in full (numbers it, applies its items). When it was paid, cancelled
            // or changed meanwhile, markPaid() puts this share on the refund list.
            'invoice_payment' => ($inv = Invoice::find($meta['invoice_id'] ?? 0)) && $this->markPaid(
                $inv, 'mass_pay', "{$paymentId}#{$inv->id}", (float) $item->amount, $item->invoice->currency, null, ['mass_pay_invoice_id' => $item->invoice_id],
            ),
            // 'new_service' stays pending here (owner 2026-12-30): an automatic plan is built and activated right after this by the
            // Provisioner, a manual one after staff accepted the order and built it. The term starts that day.
            // Buying a domain is manual: it stays pending until staff place it at the registrar and press "Mark active".
            'new_domain' => ($d = Domain::find($item->domain_id)) && $d->status === 'pending' && $d->update([
                'pending_action' => ($meta['action'] ?? 'register') === 'transfer' ? 'transfer' : 'register',
                'pending_years' => max(1, (int) ($meta['years'] ?? 1)),
                'pending_since' => now(),
            ]),
            // Suspended services are unsuspended by the InvoicePaid listener (control panel first, then status).
            'renew_service' => ($s = Service::find($item->service_id)) && $this->cancelStaleUpgrades($s) && $s->forceFill([
                'next_due_at' => ($s->next_due_at ?? now())->copy()->addMonthsNoOverflow((int) ($meta['months'] ?? 1)),
            ] + (isset($meta['to_plan']) ? [
                'plan_slug' => $meta['to_plan'],
                'pending_plan_slug' => null,
                'recurring_amount' => $meta['recurring'] ?? $item->amount,
            ] : []))->save(),
            // Renewals are manual too: staff renew at the registrar, then "Mark renewed" extends expires_at by these years.
            'renew_domain' => ($d = Domain::find($item->domain_id)) && $d->update([
                'pending_action' => 'renew',
                'pending_years' => ($d->pending_action === 'renew' ? (int) $d->pending_years : 0) + max(1, (int) ($meta['years'] ?? 1)),
                'pending_since' => $d->pending_since ?? now(),
            ]),
            'upgrade_service' => ($s = Service::find($item->service_id)) && $this->upgradeStillValid($s, $meta, $item) && $s->update([
                'plan_slug' => $meta['to_plan'],
                'pending_plan_slug' => null,
                'recurring_amount' => $meta['new_recurring'],
            ]),
            default => null,
        };
    }

    /** Cancels unpaid upgrade invoices of a service (they were prorated to a term that is now paid for). Always true. */
    private function cancelStaleUpgrades(Service $service): bool
    {
        while ($open = $service->openInvoice('upgrade_service')) {
            $open->update(['status' => 'cancelled']);
        }

        return true;
    }

    /**
     * An upgrade invoice is prorated to one term of one plan. Paid after that term (or after another plan change) it must
     * not move the service: staff see it in the audit log and refund or credit the small amount.
     */
    private function upgradeStillValid(Service $service, array $meta, InvoiceItem $item): bool
    {
        $samePlan = ($meta['from_plan'] ?? $service->plan_slug) === $service->plan_slug;
        $sameTerm = ! isset($meta['term_end']) || ($service->next_due_at && $service->next_due_at->equalTo(\Illuminate\Support\Carbon::parse($meta['term_end'])));
        if ($samePlan && $sameTerm) {
            return true;
        }
        Audit::log('service.upgrade_stale', $service, ['invoice_id' => $item->invoice_id, 'to_plan' => $meta['to_plan'] ?? null, 'amount' => (float) $item->amount]);

        return false;
    }

    private function remainingFraction(Service $service): float
    {
        $end = $service->next_due_at;
        $start = $end->copy()->subMonthsNoOverflow(BillingCycle::from($service->cycle)->months());
        $term = $start->diffInSeconds($end);

        return $term > 0 ? max(0.0, min(1.0, now()->diffInSeconds($end) / $term)) : 0.0;
    }

    /** One message to the team chat, after the page was sent. */
    private static function tellTeam(string $text): void
    {
        dispatch(static function () use ($text) {
            app(Telegram::class)->toTeam($text);
        })->afterResponse();
    }
}
