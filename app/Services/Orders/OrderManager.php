<?php

namespace App\Services\Orders;

use App\Mail\OrderConfirmation;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Rules\Gstin;
use App\Services\Billing\BillingService;
use App\Services\Billing\TaxCalculator;
use App\Services\Billing\WalletService;
use App\Services\Cart\Cart;
use App\Services\Cart\FreeDomains;
use App\Services\Cart\Promotions;
use App\Services\Domains\DomainAvailability;
use App\Services\Domains\DomainOrderRule;
use App\Services\Domains\PrimaryDomain;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use App\Support\TransactionIds;
use App\Support\WhmcsSync;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The WHMCS-style Orders module (Admin\OrderController):
 *   - accept / cancel / mark fraud / set back to pending / delete an order (all audited);
 *   - "Add new order": staff place an order for a client. Lines are priced exactly like the cart (Cart::priceItems,
 *     PricingService), promo codes by Promotions, tax by TaxCalculator, all through BillingService::placeOrder().
 *     The only amount staff may type is a per-line price override (orders.manage), audited with the original price.
 * Accept runs the same automation as the InvoicePaid listener for paid items: Provisioner::create() for services and
 * DomainOperations::activate() for domains (which keeps the manual domain policy: only TLDs with auto-purchase on are bought).
 */
class OrderManager
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PricingService $pricing,
        private readonly TaxCalculator $tax,
        private readonly WalletService $wallet,
        private readonly Provisioner $provisioner,
        private readonly DomainOperations $domains,
    ) {}

    /**
     * Accepts the order and runs the automation for every paid item. Returns notes for staff (failures, waiting items).
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function accept(Order $order, User $staff): array
    {
        if (in_array($order->status, ['cancelled', 'fraud'], true)) {
            return [false, ['Set the order back to pending before accepting it.']];
        }
        if ($order->awaitsPayment()) {
            return [false, ['Order '.$order->number.' is not paid yet, so it cannot be accepted. Record the payment on its invoice first.']];
        }
        // Accepted first (owner 2026-12-30, like WHMCS): from here its services and domains may become active.
        $order->refresh()->forceFill(['status' => 'active', 'accepted_at' => now(), 'accepted_by_id' => $staff->id])->save();
        $notes = [];
        $paid = $order->invoices()->whereIn('status', ['paid', 'partially_refunded'])->with('items')->get();
        foreach ($paid->flatMap->items as $item) {
            $meta = $item->meta ?? [];
            if ($item->kind === 'new_service' && ! ($meta['setup'] ?? false) && ($service = Service::find($item->service_id))) {
                if ($service->status !== 'pending') {
                    continue; // running already (also one staff bought or built by hand): never a second purchase
                }
                if (! $this->provisioner->create($service)) {
                    $notes[] = 'Service #'.$service->id.': '.$service->fresh()->provisioning_error;
                } elseif ($service->renewsThroughTeam()) {
                    $notes[] = $service->name().': now open it and enter the IP address, username and password. It is active from then on.';
                } elseif ($service->isHosting() && $service->fresh()->status === 'pending') {
                    $notes[] = 'Service #'.$service->id.': this plan has no automatic set-up, so no account was made. Create it on the server, then save the server, username and status Active under Product details (or set the plan to Automatic and press Create account).';
                }
            } elseif ($item->kind === 'new_domain' && ($domain = Domain::find($item->domain_id)) && $domain->status === 'pending') {
                [, $message] = $this->domains->activate($domain, $meta['action'] ?? 'register', (int) ($meta['years'] ?? 1));
                if ($message) {
                    $notes[] = $domain->name.': '.$message;
                }
            }
        }
        Audit::log('order.accepted', $order, ['number' => $order->number, 'notes' => $notes]);

        return [true, $notes];
    }

    /**
     * A payment the client made outside the website (WhatsApp, UPI, bank), recorded by staff with its transaction ID (owner 2027-01-01).
     * $withGst false = the client paid the price only: the invoice is a normal one without GST, like a payment from the wallet.
     *
     * @param  Invoice|Closure(): Invoice  $invoice  a closure raises it only after the transaction ID is found free
     */
    public function recordPayment(Invoice|Closure $invoice, User $staff, string $method, string $reference, bool $withGst): Invoice
    {
        return TransactionIds::once($reference, fn () => $this->recordNow($invoice instanceof Closure ? $invoice() : $invoice, $staff, $method, $reference, $withGst));
    }

    /**
     * Staff record a payment that includes GST and type the client's GSTIN: saved on the account, so this invoice (and later
     * ones) is a GST invoice. Only fills an empty GSTIN, never replaces one. Call it before the invoice is paid.
     */
    public function addGstin(User $client, mixed $gstin): void
    {
        $gstin = strtoupper(str_replace(' ', '', is_string($gstin) ? $gstin : ''));
        if ($gstin === '' || filled($client->gstin) || ! $client->isIndian()) {
            return;
        }
        Validator::make(['gstin' => $gstin], ['gstin' => [new Gstin((string) $client->state)]])->validate();
        $client->update(['gstin' => $gstin]);
    }

    private function recordNow(Invoice $invoice, User $staff, string $method, string $reference, bool $withGst): Invoice
    {
        $reference = trim($reference);
        $paid = DB::transaction(function () use ($invoice, $staff, $method, $reference, $withGst) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'unpaid') {
                throw ValidationException::withMessages(['reference' => 'This invoice is not waiting for payment any more. Reload the page.']);
            }
            if (! $withGst) {
                $this->wallet->applyWalletPrice($invoice);
            }

            return $this->billing->markPaid($invoice, 'manual', 'manual-'.$invoice->id.'-'.$reference, $invoice->balance(), $invoice->currency,
                null, ['method' => $method, 'reference' => $reference, 'recorded_by' => $staff->id]);
        });
        Audit::log('invoice.marked_paid', $paid, ['method' => $method, 'reference' => $reference, 'with_gst' => $withGst, 'amount' => (float) $paid->total, 'order' => $paid->order?->number]);

        return $paid;
    }

    /** What cancelling an order does with a hosting account or VPS that is already running. */
    public const SERVER_ACTIONS = ['suspend', 'terminate', 'keep'];

    /**
     * Cancel (or mark fraud): the order, its unpaid invoices and everything in it, live services included (owner 2026-12-25), so
     * the client no longer sees them as active and no renewal is billed. $server says what happens on the server: suspend (files
     * stay), terminate (account and files deleted) or keep. A server that refuses is reported in the notes; the service is
     * cancelled here all the same. A registered domain stays the client's unless $cancelDomains (nothing is undone at the registrar).
     * Orders of a WHMCS that is still open only lose their pending items: WHMCS decides about the live ones.
     *
     * @return list<string> notes for staff
     */
    public function cancel(Order $order, string $status = 'cancelled', string $server = 'suspend', bool $cancelDomains = false): array
    {
        $status = $status === 'fraud' ? 'fraud' : 'cancelled';
        DB::transaction(function () use ($order, $status) {
            $this->cancelInvoices($order->invoices()->where('status', 'unpaid')->pluck('id')->all());
            $order->services()->where('status', 'pending')->update(['status' => 'cancelled']);
            $order->domains()->where('status', 'pending')->update([
                'status' => 'cancelled', 'pending_action' => null, 'pending_years' => null, 'pending_since' => null,
            ]);
            $order->forceFill(['status' => $status])->save();
        });

        $notes = [];
        $live = $order->services()->whereIn('status', ['active', 'suspended'])->get();
        $liveDomains = $order->domains()->where('status', 'active')->get();
        if ($order->legacy_whmcs_order_id && ! WhmcsSync::closed()) {
            if ($live->isNotEmpty() || $liveDomains->isNotEmpty()) {
                $notes[] = 'Its live services and domains come from WHMCS: cancel them in WHMCS, the live sync brings the change here.';
            }
        } else {
            foreach ($live as $service) {
                array_push($notes, ...$this->cancelService($service, $order, $status, $server));
            }
            foreach ($liveDomains as $domain) {
                if ($cancelDomains) {
                    $domain->forceFill(['status' => 'cancelled', 'pending_action' => null, 'pending_years' => null, 'pending_since' => null])->save();
                    Audit::log('domain.cancelled', $domain, ['order' => $order->number]);
                    $notes[] = $domain->name.' is cancelled here (it stays registered at the registrar).';
                } else {
                    $notes[] = $domain->name.' is registered and stays active.';
                }
            }
        }
        if ($order->invoices()->billable()->where('status', 'paid')->exists()) {
            $notes[] = 'The paid invoice stays paid: refund it from the invoice page if the money goes back.';
        }
        Audit::log($status === 'fraud' ? 'order.fraud' : 'order.cancelled', $order, ['number' => $order->number, 'server' => $live->isNotEmpty() ? $server : null,
            'invoices_cancelled' => $order->invoices()->where('status', 'cancelled')->count(), 'notes' => $notes]);

        return $notes;
    }

    /** One live service of a cancelled order. @return list<string> */
    private function cancelService(Service $service, Order $order, string $status, string $server): array
    {
        $old = $service->status;
        $label = $service->name().($service->domain ? ' ('.$service->domain.')' : '');
        $built = $service->vm_id || $service->provider_order_id || ($service->server_id && $service->username);
        $ok = match ($server) {
            'terminate' => $this->provisioner->terminate($service),
            'suspend' => $this->provisioner->suspend($service, $status === 'fraud' ? 'Order marked as fraud' : 'Order cancelled'),
            default => true,
        };
        if ($service->status !== 'terminated') {
            $service->forceFill(['status' => 'cancelled', 'terminated_at' => $service->terminated_at ?? now()])->save();
        }
        foreach (['renew_service', 'upgrade_service'] as $kind) {
            $open = $service->openInvoice($kind);
            if ($open && $open->items()->count() === 1) {
                $this->cancelInvoices([$open->id]);
            }
        }
        Audit::log('service.cancelled', $service, ['from' => $old, 'reason' => 'Order '.$order->number, 'server' => $built ? $server : null, 'server_ok' => $ok]);

        if (! $ok) {
            return [$label.' is cancelled here, but the server refused to '.$server.' the account: '.$service->provisioning_error.' Do it on the server.'];
        }

        return [$label.' is cancelled'.match (true) {
            ! $built => '.',
            $server === 'terminate' => ' and its account is deleted from the server.',
            $server === 'suspend' => ' and its account is suspended on the server (files kept).',
            default => '. The account on the server still runs.',
        }];
    }

    /** Cancels unpaid invoices and any open "Pay all" payment that includes one of them. @param list<int> $ids */
    private function cancelInvoices(array $ids): void
    {
        Invoice::whereKey($ids)->where('status', 'unpaid')->update(['status' => 'cancelled']);
        foreach ($ids as $id) {
            Invoice::where('type', 'mass_pay')->where('status', 'unpaid')
                ->whereHas('items', fn ($q) => $q->where('kind', 'invoice_payment')->where('meta->invoice_id', $id))
                ->update(['status' => 'cancelled']);
        }
    }

    /**
     * Back to pending. A cancelled / fraud order gets its never-paid invoice and its cancelled items back, except
     * domains someone else holds or ordered since. A service whose account still exists on the server runs again.
     *
     * @return list<string> notes for staff
     */
    public function setPending(Order $order): array
    {
        // The same lock as a new order for these names, so nobody can order one between the check and the write.
        $locks = [];
        try {
            foreach ($order->domains()->orderBy('name')->pluck('name')->unique() as $name) {
                ($lock = \Illuminate\Support\Facades\Cache::lock('order-domain:'.$name, 60))->block(15);
                $locks[] = $lock;
            }

            return $this->backToPending($order);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw ValidationException::withMessages(['order' => 'Someone is ordering a domain of this order right now. Try again in a minute.']);
        } finally {
            foreach ($locks as $lock) {
                $lock->release();
            }
        }
    }

    /** @return list<string> */
    private function backToPending(Order $order): array
    {
        $built = collect();
        $whmcs = $order->legacy_whmcs_order_id && ! WhmcsSync::closed(); // WHMCS decides about its live services
        $accepted = $order->accepted_at !== null;
        // Coming back from cancelled is ordering again: a domain registered meanwhile (with us or elsewhere) stays cancelled.
        $taken = $this->takenMeanwhile($order);
        if ($taken && ! $order->invoices()->billable()->whereIn('status', ['paid', 'partially_refunded'])->exists()) {
            throw ValidationException::withMessages(['order' => 'Order '.$order->number.' stays cancelled. '.implode(' ', $taken).' Place a new order without it.']);
        }
        // What was live before comes back as it was; what was never activated waits for Accept again.
        OrderGate::allow(fn () => DB::transaction(function () use ($order, &$built, $whmcs, $accepted, $taken) {
            if (in_array($order->status, ['cancelled', 'fraud'], true)) {
                $order->invoices()->billable()->where('status', 'cancelled')->whereDoesntHave('payments', fn ($q) => $q->where('status', 'captured'))
                    ->update(['status' => 'unpaid']);
                // A new chance to pay: with the old due date the overdue run would cancel it again the next morning.
                $order->invoices()->billable()->where('status', 'unpaid')->whereNull('legacy_whmcs_invoice_id')->whereDate('due_at', '<', today())
                    ->update(['due_at' => today()->addDays((int) config('billing.due_days')), 'overdue_notified_at' => null, 'overdue_alerted_at' => null]);
                foreach ($order->services()->where('status', 'cancelled')->get() as $service) {
                    if (! $service->activated_at || (! $service->server_id && ! $service->vm_id && ! $service->provider_order_id)) {
                        $service->forceFill(['status' => 'pending', 'terminated_at' => null])->save();
                    } elseif (! $whmcs) {
                        $service->forceFill(['status' => $service->suspended_at ? 'suspended' : 'active', 'terminated_at' => null])->save();
                        $built->push($service);
                    }
                }
                foreach ($order->domains()->where('status', 'cancelled')->get() as $domain) {
                    if (! isset($taken[$domain->name])) {
                        $domain->update(['status' => $domain->registered_at && $accepted ? 'active' : 'pending']);
                    }
                }
            }
            $paid = $order->invoices()->billable()->whereIn('status', ['paid', 'partially_refunded'])->exists();
            $order->forceFill(['status' => $paid ? 'paid' : 'pending', 'accepted_at' => null, 'accepted_by_id' => null])->save();
        }));
        $notes = array_map(fn ($t) => $t.' It stays cancelled on this order.', array_values($taken));
        foreach ($built as $service) {
            $notes[] = $this->provisioner->unsuspend($service)
                ? $service->name().' is active again.'
                : $service->name().' is still suspended: '.$service->provisioning_error;
        }
        if ($built->isNotEmpty() && $order->fresh()->status === 'active') {
            $order->refresh()->forceFill(['status' => 'paid', 'accepted_at' => null])->save(); // staff asked for pending: running services do not settle it
        }
        Audit::log('order.pending', $order, ['number' => $order->number, 'notes' => $notes]);

        return $notes;
    }

    /** @return array<string, string> cancelled domains of a cancelled order that someone registered meanwhile: name => why it cannot come back */
    private function takenMeanwhile(Order $order): array
    {
        if (! in_array($order->status, ['cancelled', 'fraud'], true)) {
            return [];
        }
        $lines = [];
        foreach ($order->domains()->where('status', 'cancelled')->get() as $domain) {
            $item = \App\Models\InvoiceItem::where('domain_id', $domain->id)->where('kind', 'new_domain')->first();
            // Registered through this very order: the registry rightly calls it registered, so only our own records count.
            $lines[] = ['domain' => $domain->name, 'action' => $domain->registered_at ? 'transfer' : ($item?->meta['action'] ?? 'register')];
        }

        return $lines ? app(DomainOrderRule::class)->errors($lines, null, strict: false) : [];
    }

    /** Deletes a cancelled / fraud order with its cancelled items and never-paid invoices. Paid invoices are kept (tax records). */
    public function delete(Order $order): void
    {
        abort_unless(in_array($order->status, ['cancelled', 'fraud'], true), 422, 'Only cancelled or fraud orders can be deleted.');
        Audit::log('order.deleted', $order, ['number' => $order->number, 'client' => $order->user_id, 'total' => (string) $order->total, 'currency' => $order->currency]);
        DB::transaction(function () use ($order) {
            $order->invoices()->where('status', 'cancelled')->whereNull('number')
                ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['captured', 'refund_due']))->get()->each->delete();
            $order->services()->where('status', 'cancelled')->whereNull('server_id')->whereNull('vm_id')->delete();
            $order->domains()->where('status', 'cancelled')->delete();
            $order->delete();
        });
    }

    /**
     * Staff "Add new order" for $client. $input (validated by the controller):
     *   currency?, products: [[slug, cycle, domain?, override?]], domains: [[action register|transfer|renew, name?, domain_id?, years?, epp?, override?]],
     *   promo_code?, payment invoice|wallet|paid, method?, reference?, send_email?, run_automation?
     *
     * @return array{0: Invoice, 1: list<string>} the order's invoice and notes for staff
     */
    public function placeForClient(User $client, User $staff, array $input, ?string $ip = null): array
    {
        // Paid outside the site: its transaction ID must be free, like on the invoice page (one payment = one use).
        return ($input['payment'] ?? '') === 'paid'
            ? TransactionIds::once((string) $input['reference'], fn () => $this->placeNow($client, $staff, $input, $ip))
            : $this->placeNow($client, $staff, $input, $ip);
    }

    private function placeNow(User $client, User $staff, array $input, ?string $ip): array
    {
        $currency = $this->billing->currencyFor($client, $input['currency'] ?? null);
        $promo = filled($input['promo_code'] ?? null) ? PromoCode::findByCode($input['promo_code']) : null;
        [$lines, $eppCodes, $planDomains, $overrides, $freeNotes] = $this->buildLines($client, $input, $currency, $promo);

        if (filled($input['promo_code'] ?? null)) {
            $result = $promo ? app(Promotions::class)->evaluate($promo, $lines, $currency, $client) : ['error' => 'That code does not exist.'];
            if ($result['error']) {
                throw ValidationException::withMessages(['promo_code' => $result['error']]);
            }
        }

        $payment = $input['payment'] ?? 'invoice';
        if ($payment === 'wallet') {
            $discount = $promo ? app(Promotions::class)->evaluate($promo, $lines, $currency, $client)['discount'] : 0.0;
            $total = round(array_sum(array_column($lines, 'amount')) - $discount, 2); // wallet price: no GST on top
            if ($total > 0 && ! $this->wallet->canPay($client, $total, $currency)) {
                throw ValidationException::withMessages(['payment' => 'The client\'s wallet balance is not enough for this order ('
                    .$this->pricing->format($total, $currency, 2).'). Add funds first or raise an invoice.']);
            }
        }

        $invoice = $this->billing->placeOrder($client, $lines, $currency, $eppCodes, $planDomains, $promo, ['ip' => $ip, 'placed_by' => $staff->id]);
        $order = $invoice->order;
        Audit::log('order.created_by_staff', $order, [
            'number' => $order->number, 'client' => $client->id, 'currency' => $currency, 'payment' => $payment,
            'lines' => array_map(fn ($l) => Str::limit($l['title'].' · '.($l['detail'] ?? ''), 120), $lines),
            'promo' => $promo?->code,
        ]);
        foreach ($overrides as $o) {
            Audit::log('order.price_override', $order, $o + ['number' => $order->number, 'currency' => $currency]);
        }

        $notes = $freeNotes;
        if ($invoice->isPaid()) {
            $notes[] = $promo ? 'Nothing to pay: the promo code covers the whole order.' : 'Nothing to pay on this order.';
        } elseif ($payment === 'wallet') {
            $invoice = $this->wallet->payInvoice($invoice);
        } elseif ($payment === 'paid') {
            $invoice = $this->recordNow($invoice, $staff, $input['method'] ?? 'bank', (string) $input['reference'], ($input['received'] ?? 'gst') !== 'price');
        }

        if (! empty($input['run_automation'])) {
            if ($invoice->isPaid()) {
                [, $notes] = $this->accept($order->fresh(), $staff);
            } else {
                $notes[] = 'Automation runs when the invoice is paid.';
            }
        }
        if (! empty($input['send_email'])) {
            try {
                Mail::to($client->email)->queue(new OrderConfirmation($order->fresh(), $invoice->fresh()));
            } catch (Throwable $e) {
                report($e);
                $notes[] = 'The confirmation email could not be queued.';
            }
        }

        return [$invoice->fresh(), $notes];
    }

    /**
     * @return array{0: list<array>, 1: array<string,string>, 2: array<string,string>, 3: list<array>, 4: list<string>} lines, EPP codes, plan domains, overrides, notes about free domains
     */
    private function buildLines(User $client, array $input, string $currency, ?PromoCode $promo = null): array
    {
        $raw = $planDomains = $eppCodes = $renewals = $overrideFor = $hostingDomains = [];
        $errors = [];
        $availability = app(DomainAvailability::class);

        foreach (array_values($input['products'] ?? []) as $i => $p) {
            if (blank($p['slug'] ?? null)) {
                continue;
            }
            $id = 'p'.$i;
            $plan = $this->pricing->plan($p['slug']);
            if (! $plan) {
                $errors["products.$i.slug"] = 'That plan is not available.';

                continue;
            }
            $cycle = ($p['cycle'] ?? null) ?: $this->pricing->defaultCycle($p['slug']);
            if (! in_array($cycle, $this->pricing->cycles($p['slug']), true)) {
                $errors["products.$i.cycle"] = $plan['name'].' is not sold for that billing cycle.';

                continue;
            }
            $raw[$id] = ['type' => 'plan', 'slug' => $p['slug'], 'cycle' => $cycle];
            if (blank($p['domain'] ?? null) && Service::groupNeedsDomain($plan['group'] ?? null)) {
                $errors["products.$i.domain"] = 'Enter the primary domain: the hosting account is created for it.';
            }
            if (filled($p['domain'] ?? null)) {
                $name = DomainAvailability::normalise((string) $p['domain']);
                if ($name && in_array($name, $hostingDomains, true) && Service::groupNeedsDomain($plan['group'] ?? null)) {
                    $errors["products.$i.domain"] = 'Two hosting plans cannot share one domain. Give each plan its own main domain.';
                } elseif (! $name || ! str_contains($name, '.')) {
                    $errors["products.$i.domain"] = 'Enter a domain like clientsite.in.';
                } else {
                    $planDomains[$id] = $name;
                    if (Service::groupNeedsDomain($plan['group'] ?? null)) {
                        $hostingDomains[] = $name;
                        if ($error = app(PrimaryDomain::class)->error($name, $client)) {
                            $errors["products.$i.domain"] = $error;
                        }
                    }
                }
            }
            $overrideFor[$id] = $p['override'] ?? null;
        }

        foreach (array_values($input['domains'] ?? []) as $i => $d) {
            $action = $d['action'] ?? null;
            if (blank($action) || ($action === 'renew' ? blank($d['domain_id'] ?? null) : blank($d['name'] ?? null))) {
                continue;
            }
            $id = 'd'.$i;
            if ($action === 'renew') {
                $domain = $client->domains()->find((int) $d['domain_id']);
                $years = max(1, min(10, (int) ($d['years'] ?? 1)));
                // The client's own yearly price first, as on every renewal; the list price only when there is none.
                $price = $domain && (float) $domain->recurring_amount > 0 ? (float) $domain->recurring_amount
                    : ($domain ? $this->pricing->tldPrice($domain->tld, 'renew', $currency) : null);
                $renewal = $domain?->renewal();
                // Past the grace period clients cannot renew any more, but staff can still order a restore.
                $restore = $domain && in_array($domain->status, ['active', 'expired'], true) && ! $domain->pending_action
                    && $domain->expires_at?->copy()->addDays((int) config('registrars.renewal_grace_days', 30))->isPast();
                $error = match (true) {
                    ! $domain || in_array($domain->status, ['cancelled'], true) => 'Pick one of the client\'s domains.',
                    $domain->currency !== $currency => $domain->name.' is billed in '.$domain->currency.', not '.$currency.'.',
                    $domain->openInvoice() !== null => $domain->name.' already has an unpaid invoice.',
                    ! $renewal['open'] && ! $restore => $domain->name.': '.$renewal['reason'],
                    $years > $renewal['max_years'] && ! $restore => $domain->name.' can be renewed for '.$renewal['max_years'].' '.Str::plural('year', $renewal['max_years']).' at most now.',
                    $price === null => 'No renewal price for .'.$domain->tld.'.',
                    default => null,
                };
                if ($error) {
                    $errors["domains.$i.domain_id"] = $error;

                    continue;
                }
                $renewals[$id] = [
                    'id' => $id, 'type' => 'renew', 'domain_id' => $domain->id, 'domain' => $domain->name, 'tld' => $domain->tld,
                    'years' => $years, 'title' => $domain->name, 'detail' => 'Renew for '.$years.' '.Str::plural('year', $years),
                    'amount' => round($price * $years, 2), 'renewal' => $price,
                ];
                $raw[$id] = null; // keeps the line order
                $overrideFor[$id] = $d['override'] ?? null;

                continue;
            }

            $name = DomainAvailability::normalise((string) $d['name']);
            $split = $name ? $availability->split($name) : null;
            if (! $split || str_contains($split[0], '.')) {
                $errors["domains.$i.name"] = 'Enter a domain with an extension we offer, like example.in.';

                continue;
            }
            $problem = app(DomainOrderRule::class)->errors([['domain' => $name, 'action' => $action]], null, strict: false);
            if ($problem) {
                $errors["domains.$i.name"] = $problem[$name];

                continue;
            }
            $tld = $this->pricing->tld($split[1]);
            $years = $action === 'transfer' ? 1 : $this->pricing->tldTerm($split[1], isset($d['years']) ? (int) $d['years'] : null);
            if ($action === 'transfer') {
                $epp = trim((string) ($d['epp'] ?? ''));
                if (strlen($epp) < 6 || preg_match('/\s/', $epp)) {
                    $errors["domains.$i.epp"] = 'Enter the EPP (authorisation) code for the transfer.';

                    continue;
                }
                $eppCodes[$id] = $epp;
            }
            $raw[$id] = ['type' => 'domain', 'domain' => $name, 'tld' => $split[1], 'action' => $action, 'years' => $years];
            $overrideFor[$id] = $d['override'] ?? null;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (! $raw) {
            throw ValidationException::withMessages(['products' => 'Add at least one product or domain.']);
        }

        $priced = collect(app(Cart::class)->priceItems(array_filter($raw), $currency))->keyBy('id');
        $lines = [];
        foreach (array_keys($raw) as $id) {
            $line = $renewals[$id] ?? $priced->get($id);
            if (! $line) {
                throw ValidationException::withMessages([str_starts_with($id, 'p') ? 'products' : 'domains' => 'A line has no price in '.$currency.'.']);
            }
            $lines[] = $line;
        }
        if (app(Cart::class)->needsServer($lines, $client)) {
            throw ValidationException::withMessages(['products' => 'A management plan runs on a VPS. Add a VPS to this order, or the client needs one first.']);
        }

        $lines = app(FreeDomains::class)->apply($lines, $promo); // as in the cart: a yearly plan and its free domain in one order

        // Staff price override: replaces the line's first payment (setup included). The renewal price is not changed.
        $overrides = $freeNotes = $freeFor = [];
        foreach ($lines as $k => $line) {
            $value = $overrideFor[$line['id']] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $value = round((float) $value, 2);
            $overrides[] = ['line' => $line['title'], 'original' => (float) $line['amount'], 'override' => $value];
            $lines[$k]['amount'] = $value;
            if ($line['type'] === 'plan') {
                $lines[$k]['price'] = $value;
                $lines[$k]['setup'] = 0.0;
            } elseif ($line['type'] === 'domain' && $line['action'] === 'register' && $value <= 0 && ! isset($line['free_with'])) {
                // The free domain of a yearly plan the client bought earlier: noted on that plan, so that it is given only once.
                if ($service = app(FreeDomains::class)->openFor($client, $line['tld'], $freeFor)) {
                    $lines[$k]['free_service'] = $freeFor[] = $service->id;
                    $freeNotes[] = $line['domain'].' is the free domain of '.$service->name().' (service #'.$service->id.').';
                } else {
                    $freeNotes[] = 'Check '.$line['domain'].': it was ordered at price 0, but this client has no paid yearly plan with an unused free .'.$line['tld'].' domain.';
                }
            }
        }

        return [$lines, $eppCodes, $planDomains, $overrides, $freeNotes];
    }
}
