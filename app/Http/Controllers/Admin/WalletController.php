<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Billing\WalletService;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client wallets (billing staff). The sales team takes the payment (WhatsApp, UPI, bank), then adds it here against
 * the client with the payment's transaction ID (unique); corrections need a reason, and a credit a reference too.
 * Every change is in the audit log (staff, amount, transaction ID).
 */
class WalletController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);
        // "Add funds" on this page: find the client (email, name, client #, domain, support PIN), then the form.
        $find = trim((string) $request->query('find'));
        $client = $request->filled('client') ? User::where('role', 'client')->find((int) $request->query('client')) : null;

        // Two views (owner 2026-12-15): "Clients with funds" (who holds how much, the point of the wallet) and the
        // movement history. WHMCS opening balances are not movements made here: listed only with source=imported.
        $tab = $request->query('tab') === 'history' || $request->filled('q') || $request->filled('source') ? 'history' : 'clients';
        $who = trim((string) $request->query('who'));
        $holders = User::where('wallet_balance', '>', 0)
            ->when($who !== '', fn ($w) => $w->search($who))
            ->orderByDesc('wallet_balance')->orderBy('name')
            ->paginate($perPage, ['*'], 'clients_page')->withQueryString();
        $opening = WalletTransaction::where('source', 'imported')->whereIn('user_id', $holders->pluck('id'))->groupBy('user_id')
            ->select('user_id', DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) as total"))->pluck('total', 'user_id');
        $lastMove = WalletTransaction::whereIn('user_id', $holders->pluck('id'))->groupBy('user_id')->select('user_id', DB::raw('MAX(created_at) as at'))->pluck('at', 'user_id');

        return view('admin.wallet.index', [
            'tab' => $tab,
            'who' => $who,
            'holders' => $holders,
            'opening' => $opening,
            'lastMove' => $lastMove,
            'find' => $find,
            'matches' => $find !== '' && ! $client ? User::where('role', 'client')->search($find)->orderBy('name')->limit(20)->get() : collect(),
            'fundClient' => $client,
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'transactions' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
            'totals' => User::where('wallet_balance', '>', 0)->groupBy('wallet_currency')
                ->select('wallet_currency', DB::raw('SUM(wallet_balance) as total'), DB::raw('COUNT(*) as clients'))->get(),
            // Of that: the WHMCS credit balance carried over by the import (not funds added here). currency => amount
            'imported' => WalletTransaction::where('source', 'imported')->groupBy('currency')
                ->select('currency', DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) as total"))->pluck('total', 'currency')->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('wallet.exported', null, ['filters' => $request->only(['q', 'source'])]);

        return AdminTable::streamCsv(
            'wallet-transactions-'.now()->format('Y-m-d').'.csv',
            [
                'ID', 'Date', 'Client #', 'Client Name', 'Client Email', 'Type', 'Source',
                'Method', 'Transaction ID', 'Note', 'Amount', 'Balance After', 'Currency', 'Recorded By',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $t) {
                    yield [
                        $t->id,
                        $t->created_at?->timezone('Asia/Kolkata')?->format('Y-m-d H:i') ?? '',
                        $t->user?->client_number ? '#'.$t->user->client_number : '',
                        $t->user?->name ?? '',
                        $t->user?->email ?? '',
                        $t->type,
                        $t->label(),
                        $t->method ? (WalletTransaction::METHODS[$t->method] ?? $t->method) : '',
                        $t->reference ?? '',
                        $t->note ?? '',
                        ($t->type === 'credit' ? '+' : '-').number_format((float) $t->amount, 2, '.', ''),
                        number_format((float) $t->balance_after, 2, '.', ''),
                        $t->currency,
                        $t->staff?->name ?? 'Client',
                    ];
                }
            }
        );
    }

    public function store(Request $request, User $user, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['topup', 'credit', 'debit'])],
            'from' => ['nullable', 'string'],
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
        $back = $request->input('from') === 'wallet' ? redirect()->route('admin.wallet') : redirect()->route('admin.clients.show', $user);

        return $back->with('status', "{$verb} {$line->currency} ".number_format((float) $line->amount, 2)." for {$user->name}"
            .($line->reference ? " (transaction ID {$line->reference})" : '')
            .'. New wallet balance: '.$line->currency.' '.number_format((float) $line->balance_after, 2).'.');
    }

    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));

        return WalletTransaction::with(['user', 'staff', 'invoice'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('reference', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->when($request->query('source'), fn ($query, $source) => $query->where('source', $source), fn ($query) => $query->where('source', '!=', 'imported'))
            ->latest('id');
    }
}
