<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payment history (owner, 2026-12-12): every money movement in one list, so staff can check any transaction ID.
 * Invoice payments (`payments`: Razorpay, Stripe, manual bank/UPI with its reference, wallet) and wallet movements
 * (`wallet_transactions`: top-ups, credits, debits, refunds; wallet-paid invoices appear once, as the invoice payment).
 * Search by client email / name / client # / PIN, invoice number or transaction ID.
 */
class TransactionController extends Controller
{
    // WHMCS credit balances carried over at import are not payments: listed only when asked for ("opening"), totalled on /admin/wallet.
    public const KINDS = ['' => 'All payments', 'invoice' => 'Invoice payments', 'wallet' => 'Wallet top-ups & adjustments', 'opening' => 'WHMCS opening balances (not payments)'];

    public const STATUSES = ['' => 'All but not paid', 'captured' => 'Paid', 'refund_due' => 'To refund', 'refunded' => 'Refunded', 'failed' => 'Failed', 'created' => 'Started, not paid'];

    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);
        $page = $this->query($request)->paginate($perPage)->withQueryString();
        $rows = $this->hydrate(collect($page->items()));

        return view('admin.transactions.index', [
            'rows' => $rows,
            'page' => $page,
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
        ]);
    }

    /**
     * Payment proofs (owner 2026-12-15): every invoice with a web address written on a line (WHMCS staff pasted payment
     * screenshot links there), next to its number, client, amount and payment. Clients never see these links.
     */
    public function proofs(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $perPage = AdminTable::perPage($request);
        $page = Invoice::query()
            ->whereHas('items', fn ($w) => $w->withLink())
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereIn('user_id', User::query()->search($q)->select('id'))
                ->orWhereHas('items', fn ($i) => $i->where('description', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->when(preg_match('/^\d+$/', $q), fn ($x) => $x->orWhere('id', (int) $q)->orWhere('legacy_whmcs_invoice_id', (int) $q))))
            ->with(['user', 'items', 'payments' => fn ($p) => $p->where('status', 'captured')])
            ->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        return view('admin.transactions.proofs', [
            'page' => $page,
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request);
        Audit::log('transactions.exported', null, ['filters' => $request->only(['q', 'kind', 'status'])]);

        return AdminTable::streamCsv('transactions-'.now()->format('Y-m-d').'.csv',
            ['Date', 'Kind', 'Client #', 'Client', 'Email', 'Invoice', 'Method', 'Transaction ID', 'Direction', 'Amount', 'Currency', 'Status', 'Recorded by', 'Note'],
            function () use ($query) {
                foreach ($query->lazy(500)->chunk(500) as $chunk) {
                    foreach ($this->hydrate(collect($chunk->values()->all())) as $r) {
                    yield [
                        $r->created_at->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'), $r->kind === 'invoice' ? 'Invoice payment' : 'Wallet', $r->user?->client_number ? '#'.$r->user->client_number : '',
                        $r->user?->name ?? '', $r->user?->email ?? '', $r->invoice?->displayNumber() ?? '', $r->method_label, $r->display_reference,
                        $r->direction === 'in' ? 'In' : 'Out', number_format((float) $r->amount, 2, '.', ''), $r->currency, $r->status_label,
                        $r->staff?->name ?? $r->by_label ?? '', $r->note ?? '',
                    ];
                    }
                }
            });
    }

    /** One list from both tables (UNION ALL), newest first. */
    private function query(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));
        $kind = (string) $request->query('kind');
        $status = (string) $request->query('status');
        $like = '%'.addcslashes($q, '%_\\').'%';
        $users = $q !== '' ? User::query()->search($q)->select('id') : null;
        $invoices = $q !== '' ? Invoice::query()->select('id')->where(fn ($w) => $w->where('number', 'like', $like)
            ->when(Invoice::idFromNumber($q), fn ($x, $id) => $x->orWhere('id', $id))) : null;

        $payments = DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->selectRaw("'invoice' as kind, payments.id as row_id, payments.created_at, invoices.user_id, payments.invoice_id, payments.gateway as method, payments.gateway_payment_id as reference, payments.amount, payments.currency, payments.status, 'in' as direction, NULL as staff_id, NULL as note, NULL as source")
            ->when($status !== '', fn ($w) => $w->where('payments.status', $status), fn ($w) => $w->whereIn('payments.status', ['captured', 'refund_due', 'refunded', 'failed']))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('payments.gateway_payment_id', 'like', $like)
                ->orWhere('payments.gateway_order_id', 'like', $like)
                ->orWhere(fn ($w) => $w->where('payments.gateway', 'whmcs')->where('payments.payload', 'like', $like)) // WHMCS transaction id
                ->orWhereIn('invoices.user_id', $users)->orWhereIn('payments.invoice_id', $invoices)));

        // Wallet-paid invoices are already listed as the invoice payment (gateway "wallet"), so their debit is left out here.
        $wallet = DB::table('wallet_transactions')
            ->selectRaw("'wallet' as kind, id as row_id, created_at, user_id, invoice_id, method, reference, amount, currency, 'captured' as status, CASE WHEN type = 'credit' THEN 'in' ELSE 'out' END as direction, staff_id, note, source")
            ->where('source', '!=', 'invoice')
            ->when($kind === 'opening', fn ($w) => $w->where('source', 'imported'), fn ($w) => $w->where('source', '!=', 'imported'))
            ->when($status !== '' && $status !== 'captured', fn ($w) => $w->whereRaw('1 = 0'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('reference', 'like', $like)->orWhere('note', 'like', $like)
                ->orWhereIn('user_id', $users)->orWhereIn('invoice_id', $invoices)));

        $union = match ($kind) {
            'invoice' => $payments,
            'wallet', 'opening' => $wallet,
            default => $payments->unionAll($wallet),
        };

        return DB::query()->fromSub($union, 't')->orderByDesc('created_at')->orderByDesc('row_id');
    }

    /** WHMCS payment gateway module name (tblaccounts.gateway) -> readable method. */
    public static function whmcsGateway(string $module): string
    {
        $module = strtolower(trim($module));

        return match (true) {
            $module === '' => 'Paid in WHMCS',
            str_contains($module, 'razorpay') => 'Razorpay',
            str_contains($module, 'stripe') => 'Stripe',
            str_contains($module, 'paypal') => 'PayPal',
            str_contains($module, 'cashfree') => 'Cashfree',
            str_contains($module, 'payu') => 'PayU',
            str_contains($module, 'phonepe') => 'PhonePe',
            str_contains($module, 'upi') => 'UPI',
            str_contains($module, 'bank') => 'Bank transfer',
            in_array($module, ['credit', 'creditbalance'], true) => 'Credit balance',
            $module === 'mailin' => 'Mail-in payment',
            default => ucwords(str_replace(['_', '-'], ' ', $module)),
        };
    }

    /** Adds the client, invoice and staff models and readable labels to raw union rows. */
    private function hydrate(Collection $rows): Collection
    {
        $payload = DB::table('payments')->whereIn('id', $rows->where('kind', 'invoice')->pluck('row_id'))->pluck('payload', 'id')
            ->map(fn ($p) => json_decode((string) $p, true) ?: []);
        $ids = $rows->pluck('user_id')->merge($rows->pluck('staff_id'))->merge($payload->pluck('recorded_by'))->filter()->unique();
        $users = User::whereIn('id', $ids)->get()->keyBy('id');
        $invoices = Invoice::whereIn('id', $rows->pluck('invoice_id')->filter()->unique())->get()->keyBy('id');
        // Imported WHMCS payments with no transaction id: WHMCS often kept it as an invoice line (e.g. a Razorpay pay_… id).
        $lineIds = DB::table('invoice_items')->whereIn('invoice_id', $rows->where('kind', 'invoice')->where('method', 'whmcs')->pluck('invoice_id')->filter()->unique())
            ->where(fn ($w) => $w->where('description', 'like', 'pay\\_%')->orWhere('description', 'like', 'txn\\_%'))->pluck('description', 'invoice_id');

        // Links WHMCS staff wrote on the invoice (payment screenshots): shown beside the payment, staff only.
        $proofs = \App\Models\InvoiceItem::query()->withLink()->whereIn('invoice_id', $invoices->keys())->get(['invoice_id', 'description', 'amount'])
            ->groupBy('invoice_id')->map(fn ($items) => $items->flatMap->links()->unique()->values()->all());

        return $rows->map(function ($r) use ($users, $invoices, $payload, $lineIds, $proofs) {
            $r->by_label = null;
            $r->proofs = $r->invoice_id ? ($proofs[$r->invoice_id] ?? []) : [];
            $r->user = $users[$r->user_id] ?? null;
            $r->staff = $r->staff_id ? ($users[$r->staff_id] ?? null) : null;
            $r->invoice = $r->invoice_id ? ($invoices[$r->invoice_id] ?? null) : null;
            $r->created_at = \Illuminate\Support\Carbon::parse($r->created_at);
            if ($r->kind === 'invoice') {
                $data = $payload[$r->row_id] ?? [];
                $method = $r->method === 'manual' ? ($data['method'] ?? 'manual') : $r->method;
                $r->method_label = match ($r->method) {
                    'manual' => 'Manual: '.(WalletTransaction::METHODS[$method] ?? ucfirst($method)),
                    'wallet' => 'Wallet',
                    'whmcs' => self::whmcsGateway((string) ($data['whmcs_gateway'] ?? '')),
                    default => ucfirst((string) $r->method),
                };
                $r->display_reference = match ($r->method) {
                    'manual' => (string) ($data['reference'] ?? $r->reference),
                    // Imported: the gateway's own transaction id from WHMCS, never our internal whmcs-{row} key.
                    'whmcs' => trim((string) ($data['transaction_id'] ?? '')) ?: (string) ($lineIds[$r->invoice_id] ?? ''),
                    default => (string) $r->reference,
                };
                if ($r->method === 'whmcs') {
                    $r->by_label = 'Paid in WHMCS';
                }
                $r->staff = isset($data['recorded_by']) ? ($users[$data['recorded_by']] ?? null) : null;
                $r->status_label = ['captured' => 'Paid', 'refund_due' => 'To refund', 'refunded' => 'Refunded', 'failed' => 'Failed', 'created' => 'Not paid'][$r->status] ?? ucfirst((string) $r->status);
            } else {
                $r->method_label = (WalletTransaction::SOURCES[$r->source] ?? ucfirst((string) $r->source))
                    .($r->method ? ': '.(WalletTransaction::METHODS[$r->method] ?? $r->method) : '');
                $r->display_reference = (string) $r->reference;
                $r->status_label = 'Done';
                if ($r->source === 'imported') {
                    // A WHMCS credit balance carried over once at import: not money added by staff.
                    $r->method_label = WalletTransaction::SOURCES['imported'];
                    $r->display_reference = '';
                    $r->by_label = 'Carried over from WHMCS';
                }
            }

            return $r;
        });
    }
}
