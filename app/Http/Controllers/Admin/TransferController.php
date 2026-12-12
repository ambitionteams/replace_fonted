<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceTransfer;
use App\Services\Transfers\ServiceTransfers;
use App\Services\Pricing\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Permanent log of service / domain transfers between client accounts (rows are never deleted), and the staff step
 * for transfers between accounts billed in different currencies: set the new currency + renewal price, then complete.
 */
class TransferController extends Controller
{
    public function index(Request $request, ServiceTransfers $transfers): View
    {
        $transfers->expireStale();
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        return view('admin.transfers.index', [
            'q' => $q,
            'status' => $status,
            'counts' => ServiceTransfer::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'transfers' => ServiceTransfer::with(['fromUser:id,name,client_number', 'toUser:id,name,client_number', 'decidedBy:id,name'])
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('item_label', 'like', "%{$q}%")->orWhere('from_email', 'like', "%{$q}%")->orWhere('to_email', 'like', "%{$q}%")))
                ->when(in_array($status, ['pending', 'awaiting_admin', 'accepted', 'declined', 'cancelled', 'expired'], true), fn ($query) => $query->where('status', $status))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(ServiceTransfer $transfer, ServiceTransfers $transfers, PricingService $pricing): View
    {
        $currency = $transfer->new_currency ?? $pricing->defaultCurrency();

        return view('admin.transfers.show', [
            'transfer' => $transfer->load(['fromUser', 'toUser', 'decidedBy', 'ticket']),
            'item' => $transfer->item(),
            'currencies' => array_keys($pricing->currencies()),
            'currency' => $currency,
            'suggested' => $transfers->suggestedAmount($transfer, $currency),
        ]);
    }

    public function approve(Request $request, ServiceTransfer $transfer, ServiceTransfers $transfers, PricingService $pricing): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys($pricing->currencies()))],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $error = $transfers->approve($transfer, $request->user(), $data['currency'], (float) $data['amount'], $data['note'] ?? null);

        return redirect()->route('admin.transfers.show', $transfer)->with($error ? 'error' : 'status', $error ?? 'Transfer completed. Both clients were emailed and the ticket was closed.');
    }

    public function reject(Request $request, ServiceTransfer $transfer, ServiceTransfers $transfers): RedirectResponse
    {
        $data = $request->validateWithBag('reject', ['reason' => ['required', 'string', 'max:500']]);
        $ok = $transfers->reject($transfer, $request->user(), $data['reason']);

        return redirect()->route('admin.transfers.show', $transfer)->with($ok ? 'status' : 'error', $ok ? 'Transfer rejected. Both clients were emailed.' : 'This transfer can no longer be rejected.');
    }
}
