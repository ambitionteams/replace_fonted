<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The client's wallet: balance, ledger and how to add funds (through the sales team; staff credit it in /admin). */
class WalletController extends Controller
{
    public function index(Request $request, BillingService $billing): View
    {
        $user = $request->user();
        $wa = config('ambition.contact.sales_whatsapp');
        $message = 'Hello Sales Team, I would like to add funds to my '.config('ambition.brand').' wallet. Account: '.$user->email.' (client #'.$user->id.'). Amount: ';

        return view('dashboard.wallet', [
            'user' => $user,
            'currency' => $user->wallet_currency ?? $billing->currencyFor($user),
            'transactions' => $user->walletTransactions()->with('invoice')->paginate(25),
            'whatsappUrl' => $wa ? 'https://wa.me/'.preg_replace('/\D/', '', $wa).'?text='.rawurlencode($message) : null,
        ]);
    }
}
