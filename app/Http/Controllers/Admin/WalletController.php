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

        return view('admin.wallet.index', [
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'transactions' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
            'totals' => User::where('wallet_balance', '>', 0)->groupBy('wallet_currency')
                ->select('wallet_currency', DB::raw('SUM(wallet_balance) as total'), DB::raw('COUNT(*) as clients'))->get(),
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
                        $t->created_at?->format('Y-m-d H:i') ?? '',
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

    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));

        return WalletTransaction::with(['user', 'staff', 'invoice'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('reference', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->when($request->query('source'), fn ($query, $source) => $query->where('source', $source))
            ->latest('id');
    }
}
