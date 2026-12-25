<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingService;
use App\Models\UsdtPayment;
use App\Services\Payments\SalesTeamGateway;
use App\Services\Pricing\PricingService;
use App\Services\Usdt\UsdtPayments;
use App\Services\Usdt\UsdtSettings;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The client's wallet: balance, ledger and how to add funds (INR, USD, EUR through the sales team; USDT by itself). */
class WalletController extends Controller
{
    public function index(Request $request, BillingService $billing, PricingService $pricing, UsdtSettings $usdt, UsdtPayments $payments): View
    {
        $user = $request->user();
        $currency = $user->wallet_currency ?? $billing->currencyFor($user);
        $message = fn (string $code) => 'Hello Sales Team, I would like to add funds to my '.config('ambition.brand').' wallet'
            .($code === 'INR' ? '' : ' by card').'. Account: '.$user->email.' (client #'.($user->client_number ?: $user->id)."). Amount in {$code}: ";

        return view('dashboard.wallet', [
            'user' => $user,
            'currency' => $currency,
            'q' => $q = ClientSearch::term($request->query('q')),
            'transactions' => ClientSearch::wallet($user->walletTransactions()->with('invoice'), $q)->paginate(25)->withQueryString()->fragment('history'),
            'currencies' => $pricing->currencies(),
            'whatsapp' => collect($pricing->currencies())->map(fn ($c, $code) => SalesTeamGateway::whatsapp($message($code)))->all(),
            'networks' => $usdt->enabled() ? array_keys($usdt->addresses()) : [],
            'minimum' => $usdt->minimum(),
            'perUsdt' => $pricing->isCurrency('USD') ? $payments->convert(1, 'USD', $currency) : null,
            'openUsdt' => UsdtPayment::where('user_id', $user->id)->whereIn('status', ['waiting', 'review'])->latest('id')->limit(5)->get(),
        ]);
    }
}
