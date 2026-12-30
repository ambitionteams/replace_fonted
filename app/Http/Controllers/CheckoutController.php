<?php

namespace App\Http\Controllers;

use App\Http\Requests\BillingDetailsRequest;
use App\Models\Service;
use App\Services\Billing\BillingService;
use App\Services\Billing\TaxCalculator;
use App\Services\Billing\WalletService;
use App\Services\Cart\Cart;
use App\Services\Domains\DomainAvailability;
use App\Services\Domains\PrimaryDomain;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\SalesTeamGateway;
use App\Services\Pricing\PricingService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cart -> billing address -> review with GST -> order + invoice -> payment gateway.
 * The billing address decides the tax and the default currency (INR in India, or the one the client chose; USD or EUR elsewhere): tax (CGST+SGST, IGST or 0% export).
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly Cart $cart,
        private readonly BillingService $billing,
        private readonly TaxCalculator $tax,
        private readonly GatewayManager $gateways,
        private readonly PricingService $pricing,
        private readonly WalletService $wallet,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->cart->count() === 0) {
            return redirect()->route('cart.index');
        }
        $user = $request->user();
        if ($this->cart->needsServer($this->cart->lines(), $user)) {
            return redirect()->route('cart.index')->with('error', 'A management plan runs on a VPS. Add a VPS to your order first.');
        }

        if (! $user->hasBillingAddress() || $request->boolean('edit')) {
            return view('checkout.address', ['user' => $user]);
        }

        $currency = $this->billing->currencyFor($user, $this->pricing->currency());
        $summary = $this->cart->summary($currency, $user);
        $lines = $summary['lines'];
        $totals = $this->tax->compute($summary['total'], $this->tax->regimeFor($user));
        $walletPrice = round($summary['total'], 2); // from the wallet: the price only, no GST (owner 2026-12-25)
        $domainsInCart = array_column(array_filter($lines, fn ($l) => $l['type'] === 'domain'), 'domain');

        // Each hosting plan starts with its own domain from this order; more plans than domains leaves the rest empty.
        $hostingIds = array_column(array_filter($lines, fn ($l) => $l['type'] === 'plan' && Service::groupNeedsDomain($l['group'] ?? null)), 'id');
        $hostingDomains = [];
        foreach ($hostingIds as $i => $id) {
            $hostingDomains[$id] = $domainsInCart[$i] ?? null;
        }

        return view('checkout.index', [
            'user' => $user,
            'currency' => $currency,
            'lines' => $lines,
            'subtotal' => $summary['subtotal'],
            'promo' => $summary['promo'],
            'discount' => $summary['discount'],
            'promoError' => $summary['promo_error'],
            'totals' => $totals,
            'taxLines' => TaxCalculator::lines($totals),
            'gateways' => $this->gateways->forCurrency($currency),
            // Card through the sales team: no order is placed, the client messages them with the cart (owner 2026-12-25).
            'salesUrl' => SalesTeamGateway::whatsapp('Hello Sales Team, I would like to order and pay by card in '.$currency.":\n"
                .implode("\n", array_map(fn ($l) => '- '.$l['title'].(filled($l['detail'] ?? null) ? ', '.$l['detail'] : ''), $lines))
                ."\nTotal: ".$this->pricing->format($totals['total'], $currency, 2)."\nAccount: ".$user->email),
            'walletPrice' => $walletPrice,
            'walletCanPay' => $this->wallet->canPay($user, $walletPrice, $currency),
            'hostingDomains' => $hostingDomains,
            'suggestedDomain' => $domainsInCart[0] ?? null,
            'currencySwitched' => $currency !== $this->pricing->currency(),
        ]);
    }

    public function saveAddress(BillingDetailsRequest $request): RedirectResponse
    {
        $request->user()->update($request->billingDetails());

        return redirect()->route('checkout');
    }

    /** One order at a time per client, and each cart line only once: a second click, or a second tab, opens the order made by the first. */
    public function store(Request $request, DomainAvailability $availability): Response
    {
        $user = $request->user();
        try {
            return Cache::lock('checkout:'.$user->id, 120)->block(25, function () use ($request, $availability, $user) {
                $invoiceId = null;
                foreach (array_column($this->cart->lines(), 'id') as $id) {
                    if ($done = Cache::get($this->orderedKey($user->id, $id))) {
                        $invoiceId = $done;
                        $this->cart->remove($id);
                    }
                }
                if ($invoiceId === null) {
                    return $this->place($request, $availability);
                }
                if ($this->cart->count() === 0) {
                    $this->cart->clear();
                }

                return redirect()->route('dashboard.invoices.show', $invoiceId)->with('status', 'Your order was already placed. This is its invoice.');
            });
        } catch (LockTimeoutException) {
            return redirect()->route('dashboard.invoices')->with('error', 'Your order is still being placed. Look here again in a minute before you order again.');
        }
    }

    /** Remembers which cart lines became an order: a request that started before the cart was emptied still carries them. */
    private function orderedKey(int $userId, string $lineId): string
    {
        return "checkout-ordered:{$userId}:{$lineId}";
    }

    private function place(Request $request, DomainAvailability $availability): Response
    {
        $user = $request->user();
        if (! $user->hasBillingAddress()) {
            return redirect()->route('checkout');
        }
        // The currency the page showed, so a switch made meanwhile in another tab never changes what the client agreed to.
        $shown = $request->validate(['billed_in' => ['nullable', 'string', 'size:3']])['billed_in'] ?? null;
        $currency = $this->billing->currencyFor($user, $shown ?? $this->pricing->currency());
        $lines = $this->cart->lines($currency);
        if (! $lines || $this->cart->needsServer($lines, $user)) {
            return redirect()->route('cart.index');
        }

        $data = $request->validate([
            'gateway' => ['required', Rule::in([...array_diff(array_keys($this->gateways->forCurrency($currency)), ['sales']), 'wallet'])],
            'plan_domain' => ['array'],
            'plan_domain.*' => ['nullable', 'string', 'max:253'],
            'email_setup' => ['array'],
            'email_setup.*.username' => ['nullable', 'string', 'max:40'],
            'email_setup.*.first_name' => ['nullable', 'string', 'max:40'],
            'email_setup.*.last_name' => ['nullable', 'string', 'max:40'],
            'email_setup.*.alternate_email' => ['nullable', 'string', 'max:190'],
            'terms' => ['accepted'],
        ], [
            'gateway.required' => 'Choose how you want to pay.',
            'gateway.in' => $request->input('gateway') === 'sales' ? 'To pay by card, message our sales team on WhatsApp. No order is placed until then.' : 'Choose how you want to pay.',
            'terms.accepted' => 'Please accept the terms of service and refund policy.',
        ]);

        $planDomains = $this->planDomains($lines, $data['plan_domain'] ?? [], $user);
        $emailSetup = $this->emailSetup($lines, $data['email_setup'] ?? [], $planDomains);
        $this->ensureDomainsCanBeOrdered($lines, $availability);

        $eppCodes = [];
        foreach ($lines as $line) {
            if ($line['type'] === 'domain' && $line['action'] === 'transfer') {
                $eppCodes[$line['id']] = $this->cart->eppCode($line['id']);
            }
        }

        // A code that stopped applying (expired, used up, wrong currency) is dropped before the order is placed.
        $promo = $this->cart->promo();
        if ($promo && ($error = $this->cart->summary($currency, $user)['promo_error'])) {
            $this->cart->removePromo();
            throw ValidationException::withMessages(['cart' => ["{$promo->code}: {$error} We removed it from your cart."]]);
        }

        // Wallet: the price without GST on top, checked before the order is placed, then charged once the invoice exists.
        if ($data['gateway'] === 'wallet') {
            $price = (float) $this->cart->summary($currency, $user)['total'];
            if ($price > 0 && ! $this->wallet->canPay($user, $price, $currency)) {
                throw ValidationException::withMessages(['gateway' => 'Your wallet balance is not enough for this order. Pay online, or ask our sales team to add funds.']);
            }
        }

        // Fraud check: a risk score for staff (never blocks the order).
        $risk = app(\App\Services\Orders\FraudCheck::class)->assess($user, $request->ip(), app(\App\Services\Geo\CountryResolver::class)->resolve($request));
        $invoice = $this->billing->placeOrder($user, $lines, $currency, $eppCodes, $planDomains, $promo, ['ip' => $request->ip(), 'email_setup' => $emailSetup, 'risk' => $risk]);
        foreach ($lines as $line) {
            Cache::put($this->orderedKey($user->id, $line['id']), $invoice->id, now()->addHours(2));
        }
        $this->cart->clear();

        if ($invoice->isPaid()) { // a 100% promo code
            return redirect()->route('dashboard.invoices.show', $invoice)->with('status', 'Thank you. There is nothing to pay, your order is being set up.');
        }
        if ($data['gateway'] === 'wallet') {
            return $this->payFromWallet($invoice);
        }

        try {
            return $this->gateways->find($data['gateway'], $currency)->begin($invoice);
        } catch (Throwable $e) {
            Log::error('Could not start payment.', ['invoice' => $invoice->id, 'gateway' => $data['gateway'], 'error' => $e->getMessage()]);

            return redirect()->route('dashboard.invoices.show', $invoice)
                ->with('error', 'Your order is saved, but we could not reach the payment gateway. Please try paying again.');
        }
    }

    private function payFromWallet(\App\Models\Invoice $invoice): RedirectResponse
    {
        try {
            $invoice = $this->wallet->payInvoice($invoice);
        } catch (Throwable $e) {
            Log::warning('Wallet payment failed.', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);

            return redirect()->route('dashboard.invoices.show', $invoice)
                ->with('error', 'Your order is saved, but the wallet payment did not go through. Pay the invoice below.');
        }

        return redirect()->route('dashboard.invoices.show', $invoice)->with('status', 'Paid from your wallet. Thank you, your order is being set up.');
    }

    /** @return array<string,string> cart line id => normalised domain. Hosting and email need one; other plans may name one. */
    private function planDomains(array $lines, array $input, \App\Models\User $user): array
    {
        $out = $hosting = [];
        foreach ($lines as $line) {
            $raw = trim((string) ($input[$line['id']] ?? ''));
            if ($line['type'] === 'plan' && ($line['seats'] ?? false) && $raw === '') {
                throw ValidationException::withMessages(["plan_domain.{$line['id']}" => 'Enter the domain your email will use, like yourbusiness.in.']);
            }
            if ($line['type'] === 'plan' && $raw === '' && Service::groupNeedsDomain($line['group'] ?? null)) {
                throw ValidationException::withMessages(["plan_domain.{$line['id']}" => 'Enter the primary domain for this hosting. Your control panel account is created for it.']);
            }
            if ($line['type'] !== 'plan' || $raw === '') {
                continue;
            }
            $domain = DomainAvailability::normalise($raw);
            if (! $domain || ! str_contains($domain, '.')) {
                throw ValidationException::withMessages(["plan_domain.{$line['id']}" => 'Enter a domain like yourbusiness.in.']);
            }
            if (Service::groupNeedsDomain($line['group'] ?? null)) {
                if (isset($hosting[$domain])) {
                    throw ValidationException::withMessages(["plan_domain.{$line['id']}" => "{$domain} is already used for another hosting plan in this order. Each plan needs its own domain."]);
                }
                if ($error = app(PrimaryDomain::class)->error($domain, $user)) {
                    throw ValidationException::withMessages(["plan_domain.{$line['id']}" => $error]);
                }
                $hosting[$domain] = true;
            }
            $out[$line['id']] = $domain;
        }

        return $out;
    }

    /**
     * Email lines: the first (admin) mailbox and the recovery address, kept on the service for the provider order.
     *
     * @return array<string, array{username: string, first_name: string, last_name: string, alternate_email: string}>
     */
    private function emailSetup(array $lines, array $input, array $planDomains): array
    {
        $out = [];
        foreach ($lines as $line) {
            if ($line['type'] !== 'plan' || ! ($line['seats'] ?? false)) {
                continue;
            }
            $id = $line['id'];
            $row = (array) ($input[$id] ?? []);
            $username = strtolower(trim((string) ($row['username'] ?? '')));
            $errors = [];
            if (! preg_match('/^[a-z0-9](?:[a-z0-9._-]{0,38}[a-z0-9])?$/', $username)) {
                $errors["email_setup.{$id}.username"] = 'Use letters, numbers, dots or dashes, like admin or info.';
            }
            foreach (['first_name' => 'first name', 'last_name' => 'last name'] as $key => $label) {
                if (trim((string) ($row[$key] ?? '')) === '') {
                    $errors["email_setup.{$id}.{$key}"] = "Enter the {$label}.";
                }
            }
            $alternate = trim((string) ($row['alternate_email'] ?? ''));
            if (! filter_var($alternate, FILTER_VALIDATE_EMAIL)) {
                $errors["email_setup.{$id}.alternate_email"] = 'Enter a recovery email address.';
            } elseif (isset($planDomains[$id]) && str_ends_with(strtolower($alternate), '@'.$planDomains[$id])) {
                $errors["email_setup.{$id}.alternate_email"] = 'Use a recovery address that is not on '.$planDomains[$id].'.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $out[$id] = ['username' => $username, 'first_name' => trim((string) $row['first_name']), 'last_name' => trim((string) $row['last_name']), 'alternate_email' => $alternate];
        }

        return $out;
    }

    /** Registrations are re-checked at the registry (a name may have been taken since it went in the cart). */
    private function ensureDomainsCanBeOrdered(array $lines, DomainAvailability $availability): void
    {
        $domains = array_filter($lines, fn ($l) => $l['type'] === 'domain');
        $errors = [];

        foreach ($domains as $line) {
            if ($this->billing->liveDomainExists($line['domain'])) {
                $errors[] = "{$line['domain']} is already on an account with us. Remove it from your cart to continue.";
            }
        }

        $register = array_values(array_filter($domains, fn ($l) => $l['action'] === 'register'));
        foreach ($availability->checkMany(array_column($register, 'domain')) as $result) {
            if ($result['status'] === DomainAvailability::STATUS_REGISTERED) {
                $errors[] = "{$result['domain']} was registered by someone else a moment ago. Remove it from your cart and pick another name.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['cart' => $errors]);
        }
    }
}
