<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Client wallets (billing staff). The sales team takes the payment (WhatsApp, UPI, bank), then adds it here against
 * the client with the payment's transaction ID (unique); corrections need a reason, and a credit a reference too.
 * Every change is in the audit log (staff, amount, transaction ID).
 */
class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('admin.wallet.index', [
            'transactions' => WalletTransaction::with(['user', 'staff', 'invoice'])
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('reference', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
                ->when($request->query('source'), fn ($query, $source) => $query->where('source', $source))
                ->latest('id')->paginate(50)->withQueryString(),
            'totals' => User::where('wallet_balance', '>', 0)->groupBy('wallet_currency')
                ->select('wallet_currency', DB::raw('SUM(wallet_balance) as total'), DB::raw('COUNT(*) as clients'))->get(),
        ]);
    }

    public function store(Request $request, User $user, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['topup', 'credit', 'debit'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'currency' => ['required', Rule::in(array_keys(app(\App\Services\Pricing\PricingService::class)->currencies()))],
            'method' => ['required_if:action,topup', 'nullable', Rule::in(array_keys(WalletTransaction::METHODS))],
            'reference' => ['required_if:action,topup,credit', 'nullable', 'string', 'max:120'],
            'note' => ['required_unless:action,topup', 'nullable', 'string', 'max:255'],
        ], [
            'reference.required_if' => 'The transaction ID is required to add money to a wallet. Copy it from the UPI / bank payment (for a credit: the refund, invoice or ticket reference).',
            'method.required_if' => 'Choose how the client paid.',
            'note.required_unless' => 'Give a reason for the adjustment.',
        ]);

        $staff = $request->user();
        $amount = (float) $data['amount'];
        $line = $data['action'] === 'topup'
            ? $wallet->topUp($user, $staff, $amount, $data['currency'], $data['method'], $data['reference'], $data['note'] ?? null)
            : $wallet->adjust($user, $staff, $data['action'], $amount, $data['currency'], $data['note'], $data['reference'] ?? null);

        $verb = $line->type === 'credit' ? 'Added' : 'Deducted';

        return redirect()->route('admin.clients.show', $user)->with('status', "{$verb} {$line->currency} ".number_format((float) $line->amount, 2).'. New wallet balance: '.$line->currency.' '.number_format((float) $line->balance_after, 2).'.');
    }
}
