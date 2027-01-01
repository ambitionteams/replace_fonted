<?php

namespace App\Http\Controllers;

use App\Models\PromoCode;
use App\Services\Cart\Cart;
use App\Services\Cart\FreeDomains;
use App\Services\Cart\Promotions;
use App\Services\Domains\DomainAvailability;
use App\Services\Domains\DomainOrderRule;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly Cart $cart, private readonly PricingService $pricing) {}

    public function index(Request $request): View
    {
        $currency = $this->pricing->currency();
        $summary = $this->cart->summary($currency, $request->user());

        // Per plan line: the billing periods it offers with their savings, so the cart can switch cycles in place.
        $cycles = [];
        foreach ($summary['lines'] as $line) {
            if ($line['type'] === 'plan') {
                foreach ($this->pricing->cycles($line['slug']) as $c) {
                    $cycles[$line['id']][$c] = $this->pricing->quote($line['slug'], $c, $currency)['savings_percent'] ?? 0;
                }
            }
        }
        $hasPlan = (bool) array_filter($summary['lines'], fn ($l) => $l['type'] === 'plan');
        $hasDomain = (bool) array_filter($summary['lines'], fn ($l) => $l['type'] === 'domain');

        return view('cart.index', $summary + [
            'currency' => $currency,
            'cycles' => $cycles,
            'domainYears' => collect($summary['lines'])->filter(fn ($l) => $l['type'] === 'domain' && $l['action'] === 'register')->mapWithKeys(fn ($l) => [$l['id'] => $this->pricing->tldYears($l['tld'])])->all(),
            'needsDomain' => $hasPlan && ! $hasDomain,
            'freeDomains' => $this->unusedFreeDomains($summary['lines']),
            // A VPS without a management plan: offer cPanel & WHM + our server team as an add-on.
            'offerManagement' => array_intersect(\App\Models\Service::VPS_GROUPS, array_column($summary['lines'], 'group')) && ! in_array('vps-managed', array_column($summary['lines'], 'group'), true)
                ? $this->pricing->plans('vps-managed') : [],
        ]);
    }

    /** POST /cart/{id}/cycle: switch a plan line's billing period (validated against the plan's cycles). */
    public function cycle(Request $request, string $id): RedirectResponse
    {
        $cycle = (string) $request->validate(['cycle' => ['required', 'string']])['cycle'];
        $free = $this->freeNames();
        if (! $this->cart->setCycle($id, $cycle)) {
            throw ValidationException::withMessages(['cycle' => 'Choose a billing period this plan offers.']);
        }

        return redirect()->route('cart.index')->with('status', 'Billing period updated.'.$this->noLongerFree($free));
    }

    /** POST /cart/{id}/years: how many years a domain registration line is bought for (only terms its extension offers). */
    public function years(Request $request, string $id): RedirectResponse
    {
        $years = (int) $request->validate(['years' => ['required', 'integer', 'min:1', 'max:10']])['years'];
        if (! $this->cart->setYears($id, $years)) {
            throw ValidationException::withMessages(['years' => 'Choose a term this domain extension offers.']);
        }

        return redirect()->route('cart.index')->with('status', 'Registration period updated.');
    }

    /** POST /cart/{id}/quantity: number of mailboxes / users on an email line. */
    public function quantity(Request $request, string $id): RedirectResponse
    {
        $request->merge(['qty' => (int) $request->input('qty') + max(-1, min(1, (int) $request->input('step')))]);
        $qty = (int) $request->validate(['qty' => ['required', 'integer', 'min:1', 'max:'.\App\Services\Cart\Cart::MAX_SEATS]], [
            'qty.*' => 'Choose between 1 and '.\App\Services\Cart\Cart::MAX_SEATS.' mailboxes.',
        ])['qty'];
        if (! $this->cart->setQuantity($id, $qty)) {
            throw ValidationException::withMessages(['qty' => 'This item has no mailbox count.']);
        }

        return redirect()->route('cart.index')->with('status', 'Number of mailboxes updated.');
    }

    /** POST /cart/promo: validate a code against the current cart and keep it in the session. */
    public function applyPromo(Request $request, Promotions $promotions): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:32']], ['code.required' => 'Enter a promo code.'])['code'];
        $promo = PromoCode::findByCode($code);
        $currency = $this->pricing->currency();
        $error = $promo ? $promotions->evaluate($promo, $this->cart->lines($currency), $currency, $request->user())['error'] : 'That code is not valid.';

        if ($error) {
            return redirect()->route('cart.index')->withErrors(['code' => $error])->withInput();
        }
        $this->cart->applyPromo($promo);

        return redirect()->route('cart.index')->with('status', "Code {$promo->code} applied: {$promo->label()}.");
    }

    public function removePromo(): RedirectResponse
    {
        $this->cart->removePromo();

        return redirect()->route('cart.index')->with('status', 'Promo code removed.');
    }

    /**
     * POST /cart/add
     *   type=plan   slug=shared-plus  cycle=triennially
     *   type=domain domain=example.in     action=register|transfer  years=1
     */
    public function add(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['plan', 'domain'])],
        ]);

        if ($data['type'] === 'plan') {
            $input = $request->validate([
                'slug' => ['required', 'string', function ($attr, $value, $fail) {
                    if (! $this->pricing->plan($value)) {
                        $fail('That plan is no longer available.');
                    }
                }],
                'cycle' => ['nullable', 'string'],
            ]);
            if ($this->cart->soldByTeam($input['slug'])) {
                $message = 'This plan is ordered from our sales team on WhatsApp, not in the cart.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message, 'errors' => ['slug' => [$message]]], 422)
                    : redirect()->to($this->pricing->groupUrl($this->pricing->plan($input['slug'])['group']))->with('error', $message);
            }
            $cycle = $input['cycle'] ?? $this->pricing->defaultCycle($input['slug']);
            if (! in_array($cycle, $this->pricing->cycles($input['slug']), true)) {
                throw ValidationException::withMessages(['cycle' => 'Choose a billing period this plan offers.']);
            }
            $this->cart->addPlan($input['slug'], $cycle);
            $message = $this->pricing->plan($input['slug'])['name'].' added to your cart.';
            if ($ending = app(FreeDomains::class)->ending($input['slug'], $cycle)) {
                $message .= " It includes a free .{$ending} domain for the first year.";
            }

            // A management plan goes with a VPS: send them to pick the server it runs on.
            if (! $request->expectsJson() && $this->cart->needsServer($this->cart->lines(), $request->user())) {
                return redirect()->to($this->pricing->groupUrl('vps'))
                    ->with('status', $message.' Now choose the VPS it runs on: cPanel & WHM are installed on that server.');
            }
        } else {
            $input = $request->validate([
                'domain' => ['required', 'string', 'max:253'],
                'action' => ['nullable', Rule::in(['register', 'transfer'])],
                'years' => ['nullable', 'integer', 'min:1', 'max:10'],
                'epp_code' => ['exclude_unless:action,transfer', 'required', 'string', 'min:6', 'max:64', 'regex:/^\S+$/'],
            ], [
                'epp_code.required' => 'Enter the EPP (authorisation) code from your current registrar.',
                'epp_code.min' => 'That EPP code looks too short. Copy it exactly as your registrar sent it.',
                'epp_code.regex' => 'EPP codes do not contain spaces. Copy it exactly as your registrar sent it.',
            ]);
            $domain = DomainAvailability::normalise($input['domain']);
            $split = $domain ? app(DomainAvailability::class)->split($domain) : null;
            if (! $split || str_contains($split[0], '.')) {
                throw ValidationException::withMessages(['domain' => 'Enter a domain with an extension we offer, like example.in. For any other extension, please contact our sales team.']);
            }
            $tld = $this->pricing->tld($split[1]);
            $years = $this->pricing->tldTerm($split[1], isset($input['years']) ? (int) $input['years'] : null);
            $action = $input['action'] ?? 'register';
            if ($action === 'transfer') {
                $years = 1; // a transfer always adds exactly one year
            }
            // Owner 2026-12-31: a registered domain is never ordered again. The checkout asks once more.
            if ($errors = app(DomainOrderRule::class)->errors([['domain' => $domain, 'action' => $action]], $request->user(), final: false, strict: false)) {
                throw ValidationException::withMessages(['domain' => array_values($errors)]);
            }
            $this->cart->addDomain($domain, $split[1], $action, $years, $input['epp_code'] ?? null);
            $message = $action === 'transfer' ? "Transfer of {$domain} added to your cart." : $domain.' added to your cart.';
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'count' => $this->cart->count(), 'cart_url' => route('cart.index'), 'checkout_url' => route('checkout')]);
        }

        return redirect()->route('cart.index')->with('status', $message);
    }

    public function remove(string $id): RedirectResponse
    {
        $free = $this->freeNames();
        $this->cart->remove($id);

        return redirect()->route('cart.index')->with('status', 'Item removed from your cart.'.$this->noLongerFree($free));
    }

    /** @return list<array{plan: string, ending: string}> yearly plans in the cart whose free domain is not chosen yet */
    private function unusedFreeDomains(array $lines): array
    {
        return array_values(array_map(
            fn ($l) => ['plan' => $this->pricing->plan($l['slug'])['name'], 'ending' => $l['free_domain']],
            array_filter($lines, fn ($l) => isset($l['free_domain']) && $l['free_domain_name'] === null),
        ));
    }

    /** @return list<string> domains that are free in the cart now */
    private function freeNames(): array
    {
        return array_column(array_filter($this->cart->lines(), fn ($l) => isset($l['free_with'])), 'domain');
    }

    /** Tells the client when a change in the cart puts the normal price back on a domain that was free. */
    private function noLongerFree(array $before): string
    {
        $paid = array_intersect(array_diff($before, $this->freeNames()), array_column($this->cart->lines(), 'domain'));

        return $paid ? ' '.implode(', ', $paid).' is now at its normal price: a domain is free only with a yearly plan that includes it.' : '';
    }
}
