<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UsdtPayment;
use App\Models\UsdtTransfer;
use App\Services\Usdt\UsdtPayments;
use App\Services\Usdt\UsdtSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** USDT payments of all clients; staff decide only the ones whose amount differs. */
class UsdtController extends Controller
{
    public function index(Request $request, UsdtSettings $settings): View
    {
        $status = in_array($request->query('status'), ['waiting', 'review', 'expired', 'confirmed', 'rejected'], true) ? $request->query('status') : null;
        $q = trim((string) $request->query('q'));

        return view('admin.wallet.usdt', [
            'payments' => UsdtPayment::with(['user', 'invoice', 'reviewTransfer'])
                ->when($status, fn ($w) => $w->where('status', $status))
                ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('tx_hash', strtolower($q))->orWhere('id', preg_match('/^usdt-(\d{1,9})$/i', $q, $m) ? (int) $m[1] : 0)->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
                ->orderByRaw("CASE WHEN status = 'review' THEN 0 ELSE 1 END")->latest('id')->paginate(25)->withQueryString(),
            'unmatched' => UsdtTransfer::whereNull('usdt_payment_id')
                ->whereNotIn('id', UsdtPayment::where('status', 'review')->whereNotNull('review_transfer_id')->select('review_transfer_id'))->where('amount', '>=', 0.5)->latest('sent_at')->paginate(10, ['*'], 'transfers')->withQueryString(),
            'status' => $status,
            'q' => $q,
            'enabled' => $settings->enabled(),
        ]);
    }

    public function approve(Request $request, UsdtPayment $payment, UsdtPayments $usdt): RedirectResponse
    {
        return $usdt->approve($payment, $request->user())
            ? back()->with('status', "Added what arrived to the wallet of {$payment->user->email}.")
            : back()->with('error', 'This payment is not waiting for a check, or its transaction was already used.');
    }

    public function reject(Request $request, UsdtPayment $payment, UsdtPayments $usdt): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $usdt->reject($payment, $request->user(), $data['reason']);

        return back()->with('status', 'Payment not accepted. The client sees the reason.');
    }
}
