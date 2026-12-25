<?php

namespace App\Services\Orders;

use App\Mail\OrderConfirmation;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\TaxCalculator;
use App\Services\Billing\WalletService;
use App\Services\Cart\Cart;
use App\Services\Cart\Promotions;
use App\Services\Domains\DomainAvailability;
use App\Services\Pricing\PricingService;
use App\Services\Provisioning\Provisioner;
use App\Services\Registrars\DomainOperations;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
        $notes = [];
        $paid = $order->invoices()->where('status', 'paid')->with('items')->get();
        foreach ($paid->flatMap->items as $item) {
            $meta = $item->meta ?? [];
            if ($item->kind === 'new_service' && ! ($meta['setup'] ?? false) && ($service = Service::find($item->service_id))) {
                if (in_array($service->status, ['cancelled', 'terminated'], true)) {
                    continue;
                }
                if (! $this->provisioner->create($service)) {
                    $notes[] = 'Service #'.$service->id.': '.$service->fresh()->provisioning_error;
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
        if ($order->invoices()->billable()->where('status', 'unpaid')->exists()) {
            $notes[] = 'The invoice is not paid yet: its items are set up when it is paid.';
        }

        $order->forceFill(['status' => 'active', 'accepted_at' => now(), 'accepted_by_id' => $staff->id])->save();
        Audit::log('order.accepted', $order, ['number' => $order->number, 'notes' => $notes]);

        return [true, $notes];
    }

    /** Cancel (or mark fraud): cancels unpaid invoices and the services / domains not set up yet. Active items stay. */
    public function cancel(Order $order, string $status = 'cancelled'): void
    {
        $status = $status === 'fraud' ? 'fraud' : 'cancelled';
        DB::transaction(function () use ($order, $status) {
            $unpaid = $order->invoices()->where('status', 'unpaid')->pluck('id');
            Invoice::whereKey($unpaid)->update(['status' => 'cancelled']);
            // Open "Pay all" payments that include one of them are out of date.
            foreach ($unpaid as $id) {
                Invoice::where('type', 'mass_pay')->where('status', 'unpaid')
                    ->whereHas('items', fn ($q) => $q->where('kind', 'invoice_payment')->where('meta->invoice_id', $id))
                    ->update(['status' => 'cancelled']);
            }
            $order->services()->where('status', 'pending')->update(['status' => 'cancelled']);
            $order->domains()->where('status', 'pending')->update([
                'status' => 'cancelled', 'pending_action' => null, 'pending_years' => null, 'pending_since' => null,
            ]);
            $order->forceFill(['status' => $status])->save();
        });
        Audit::log($status === 'fraud' ? 'order.fraud' : 'order.cancelled', $order, ['number' => $order->number, 'invoices_cancelled' => $order->invoices()->where('status', 'cancelled')->count()]);
    }

    /**
     * Back to pending. A cancelled / fraud order gets its never-paid invoice and its cancelled items back, except
     * domains someone else holds or ordered since.
     */
    public function setPending(Order $order): void
    {
        DB::transaction(function () use ($order) {
            if (in_array($order->status, ['cancelled', 'fraud'], true)) {
                $order->invoices()->billable()->where('status', 'cancelled')->whereDoesntHave('payments', fn ($q) => $q->where('status', 'captured'))
                    ->update(['status' => 'unpaid']);
                $order->services()->where('status', 'cancelled')->whereNull('server_id')->whereNull('vm_id')->update(['status' => 'pending']);
                foreach ($order->domains()->where('status', 'cancelled')->get() as $domain) {
                    if (! $this->billing->liveDomainExists($domain->name)) {
                        $domain->update(['status' => 'pending']);
                    }
                }
            }
            $paid = $order->invoices()->billable()->where('status', 'paid')->exists();
            $order->forceFill(['status' => $paid ? 'paid' : 'pending', 'accepted_at' => null, 'accepted_by_id' => null])->save();
        });
        Audit::log('order.pending', $order, ['number' => $order->number]);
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
        $currency = $this->billing->currencyFor($client, $input['currency'] ?? null);
        [$lines, $eppCodes, $planDomains, $overrides] = $this->buildLines($client, $input, $currency);

        $promo = null;
        if (filled($input['promo_code'] ?? null)) {
            $promo = PromoCode::findByCode($input['promo_code']);
            $result = $promo ? app(Promotions::class)->evaluate($promo, $lines, $currency, $client) : ['error' => 'That code does not exist.'];
            if ($result['error']) {
                throw ValidationException::withMessages(['promo_code' => $result['error']]);
            }
        }

        $payment = $input['payment'] ?? 'invoice';
        if ($payment === 'wallet') {
            $discount = $promo ? app(Promotions::class)->evaluate($promo, $lines, $currency, $client)['discount'] : 0.0;
            $total = round(array_sum(array_column($lines, 'amount')) - $discount, 2); // wallet price: no GST on top
            if (! $this->wallet->canPay($client, $total, $currency)) {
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

        $notes = [];
        if ($payment === 'wallet') {
            $invoice = $this->wallet->payInvoice($invoice);
        } elseif ($payment === 'paid') {
            $reference = (string) $input['reference'];
            $invoice = $this->billing->markPaid($invoice, 'manual', 'manual-'.$invoice->id.'-'.$reference, (float) $invoice->total, $invoice->currency,
                null, ['method' => $input['method'] ?? 'bank', 'reference' => $reference, 'recorded_by' => $staff->id]);
            Audit::log('invoice.marked_paid', $invoice, ['method' => $input['method'] ?? 'bank', 'reference' => $reference, 'order' => $order->number]);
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
     * @return array{0: list<array>, 1: array<string,string>, 2: array<string,string>, 3: list<array>} lines, EPP codes, plan domains, overrides
     */
    private function buildLines(User $client, array $input, string $currency): array
    {
        $raw = $planDomains = $eppCodes = $renewals = $overrideFor = [];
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
                if (! $name || ! str_contains($name, '.')) {
                    $errors["products.$i.domain"] = 'Enter a domain like clientsite.in.';
                } else {
                    $planDomains[$id] = $name;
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
                $price = $domain ? $this->pricing->tldPrice($domain->tld, 'renew', $currency) : null;
                $error = match (true) {
                    ! $domain || in_array($domain->status, ['cancelled'], true) => 'Pick one of the client\'s domains.',
                    $domain->currency !== $currency => $domain->name.' is billed in '.$domain->currency.', not '.$currency.'.',
                    $domain->openInvoice() !== null => $domain->name.' already has an unpaid invoice.',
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
            if ($this->billing->liveDomainExists($name)) {
                $errors["domains.$i.name"] = $name.' is already on an account with us.';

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

        // Staff price override: replaces the line's first payment (setup included). The renewal price is not changed.
        $overrides = [];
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
            }
        }

        return [$lines, $eppCodes, $planDomains, $overrides];
    }
}
