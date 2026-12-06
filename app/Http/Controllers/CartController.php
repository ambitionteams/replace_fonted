<?php

namespace App\Http\Controllers;

use App\Services\Cart\Cart;
use App\Services\Domains\DomainAvailability;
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

    public function index(): View
    {
        return view('cart.index', [
            'lines' => $this->cart->lines(),
            'subtotal' => $this->cart->subtotal(),
        ]);
    }

    /**
     * POST /cart/add
     *   type=plan   slug=shared-business  cycle=triennially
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
            $cycle = $input['cycle'] ?? $this->pricing->defaultCycle($input['slug']);
            if (! in_array($cycle, $this->pricing->cycles($input['slug']), true)) {
                throw ValidationException::withMessages(['cycle' => 'Choose a billing period this plan offers.']);
            }
            $this->cart->addPlan($input['slug'], $cycle);
            $message = $this->pricing->plan($input['slug'])['name'].' added to your cart.';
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
                throw ValidationException::withMessages(['domain' => 'Enter a domain with an extension we offer, like example.in.']);
            }
            $tld = $this->pricing->tld($split[1]);
            $years = max($tld['min_years'], min($tld['max_years'], (int) ($input['years'] ?? $tld['min_years'])));
            $action = $input['action'] ?? 'register';
            if ($action === 'transfer') {
                $years = 1; // a transfer always adds exactly one year
            }
            $this->cart->addDomain($domain, $split[1], $action, $years, $input['epp_code'] ?? null);
            $message = $action === 'transfer' ? "Transfer of {$domain} added to your cart." : $domain.' added to your cart.';
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'count' => $this->cart->count(), 'cart_url' => route('cart.index')]);
        }

        return redirect()->route('cart.index')->with('status', $message);
    }

    public function remove(string $id): RedirectResponse
    {
        $this->cart->remove($id);

        return redirect()->route('cart.index')->with('status', 'Item removed from your cart.');
    }
}
